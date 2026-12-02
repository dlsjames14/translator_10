<?php
declare(strict_types=1);

/** Token packs bought with Google Play: checking, crediting (exactly once), refunds. */
final class Purchases
{
    public static function packs(bool $activeOnly): array
    {
        return Db::all('SELECT * FROM packs' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY sort, tokens');
    }

    /**
     * Checks a purchase with Google and adds its tokens. Safe to call again for the same purchase
     * (the app retries until it hears back): tokens are added only the first time.
     *
     * @return array{added: int, tokens: int, already: bool}
     */
    public static function verifyAndCredit(array $user, string $productId, string $purchaseToken): array
    {
        if (!preg_match('/^[A-Za-z0-9._\-:]{10,1000}$/', $purchaseToken)
            || !preg_match('/^[a-z0-9._]{1,100}$/', $productId)) {
            throw new ApiError(400, 'bad_purchase', 'This purchase couldn\'t be read.');
        }
        $hash = hash('sha256', $purchaseToken);
        $existing = Db::one('SELECT * FROM purchases WHERE token_hash = ?', [$hash]);
        if ($existing !== null) {
            return self::alreadyCredited($existing, $user);
        }
        $pack = Db::one('SELECT * FROM packs WHERE product_id = ?', [$productId]);
        if ($pack === null) {
            Log::warn("Purchase of unknown product $productId");
            throw new ApiError(400, 'unknown_product', 'This pack isn\'t sold any more. Contact support for help.');
        }

        $google = GooglePlay::purchase($purchaseToken);
        $state = (string) ($google['purchaseStateContext']['purchaseState'] ?? '');
        if ($state === 'PENDING') {
            throw new ApiError(202, 'pending', 'Your payment is still being processed. The tokens will be added '
                . 'as soon as Google Play confirms it.');
        }
        if ($state !== 'PURCHASED') {
            throw new ApiError(400, 'not_paid', 'Google Play says this purchase wasn\'t completed.');
        }
        $line = $google['productLineItem'][0] ?? [];
        if (($line['productId'] ?? '') !== $productId) {
            Log::warn('Purchase product mismatch: app said ' . $productId . ', Google says ' . ($line['productId'] ?? '?'));
            throw new ApiError(400, 'bad_purchase', 'This purchase doesn\'t match the pack.');
        }
        // The purchase was made for this account (the app sends the account's id to Google Play).
        if (!hash_equals((string) $user['account_ref'], (string) ($google['obfuscatedExternalAccountId'] ?? ''))) {
            Log::warn('Purchase made for another account was sent by user ' . $user['id']);
            throw new ApiError(403, 'wrong_account', 'This purchase was made while signed in to a different account.');
        }
        $quantity = max(1, min(100, (int) ($line['productOfferDetails']['quantity'] ?? 1)));
        $tokens = (int) $pack['tokens'] * $quantity;
        $isTest = isset($google['testPurchaseContext']) ? 1 : 0;

        try {
            $balance = Db::tx(static function () use ($user, $hash, $purchaseToken, $google, $productId, $quantity,
                                                     $tokens, $pack, $isTest): int {
                Db::insert('INSERT INTO purchases (user_id, token_hash, purchase_token, order_id, product_id, quantity, '
                    . 'tokens, price_micro, status, is_test, region, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$user['id'], $hash, $purchaseToken, Util::cleanText($google['orderId'] ?? '', 80), $productId,
                        $quantity, $tokens, (int) $pack['price_micro'] * $quantity, 'credited', $isTest,
                        Util::cleanText($google['regionCode'] ?? '', 8), Db::now()]);
                return Wallet::add((int) $user['id'], $tokens, 'purchase',
                    'Bought ' . $pack['title'] . ($quantity > 1 ? " ×$quantity" : '') . ($isTest ? ' (test)' : ''));
            });
        } catch (PDOException $e) {
            // Two requests for the same purchase at once: the other one added the tokens.
            $existing = Db::one('SELECT * FROM purchases WHERE token_hash = ?', [$hash]);
            if ($existing !== null) {
                return self::alreadyCredited($existing, $user);
            }
            throw $e;
        }
        self::consume($hash, $productId, $purchaseToken);
        return ['added' => $tokens, 'tokens' => $balance, 'already' => false];
    }

    private static function alreadyCredited(array $purchase, array $user): array
    {
        if ((int) ($purchase['user_id'] ?? 0) !== (int) $user['id']) {
            throw new ApiError(409, 'other_account', 'This purchase was already added to a different account.');
        }
        if ((int) $purchase['consumed'] === 0) {
            self::consume($purchase['token_hash'], $purchase['product_id'], $purchase['purchase_token']);
        }
        $balance = (int) Db::value('SELECT tokens FROM users WHERE id = ?', [$user['id']]);
        return ['added' => 0, 'tokens' => $balance, 'already' => true];
    }

    private static function consume(string $hash, string $productId, string $purchaseToken): void
    {
        try {
            if (GooglePlay::consume($productId, $purchaseToken)) {
                Db::run('UPDATE purchases SET consumed = 1 WHERE token_hash = ?', [$hash]);
            }
        } catch (Throwable $e) {
            // Tokens are already added; the app sends the purchase again next time and it's retried.
            Log::warn('Consume failed (will retry): ' . $e->getMessage());
        }
    }

    /**
     * Takes back the tokens of purchases that were refunded or charged back. Run daily
     * (cron/refunds.php) or from the admin panel. Returns how many purchases were refunded.
     */
    public static function processRefunds(): int
    {
        $since = (int) (Settings::hidden('refunds_checked_ms') ?? 0);
        if ($since <= 0) {
            $since = (time() - 30 * 86400) * 1000;   // Google keeps 30 days
        }
        $startedMs = time() * 1000;
        $count = 0;
        foreach (GooglePlay::voided($since) as $item) {
            $hash = hash('sha256', (string) ($item['purchaseToken'] ?? ''));
            $count += Db::tx(static function () use ($hash): int {
                $purchase = Db::one('SELECT * FROM purchases WHERE token_hash = ? FOR UPDATE', [$hash]);
                if ($purchase === null || $purchase['status'] !== 'credited') {
                    return 0;
                }
                Db::run('UPDATE purchases SET status = ?, refunded_at = ? WHERE id = ?',
                    ['refunded', Db::now(), $purchase['id']]);
                if ($purchase['user_id'] !== null) {
                    Wallet::add((int) $purchase['user_id'], -(int) $purchase['tokens'], 'refund',
                        'Refunded: ' . $purchase['product_id'] . ' (order ' . $purchase['order_id'] . ')');
                }
                return 1;
            });
        }
        // Overlap a day, in case Google lists a refund late (already-refunded ones are skipped).
        Settings::setHidden('refunds_checked_ms', (string) ($startedMs - 86400 * 1000));
        Settings::setHidden('refunds_checked_at', gmdate('Y-m-d H:i'));
        return $count;
    }
}
