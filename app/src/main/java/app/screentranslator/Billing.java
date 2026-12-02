package app.screentranslator;

import android.app.Activity;
import android.os.Handler;
import android.os.Looper;

import com.android.billingclient.api.BillingClient;
import com.android.billingclient.api.BillingClientStateListener;
import com.android.billingclient.api.BillingFlowParams;
import com.android.billingclient.api.BillingResult;
import com.android.billingclient.api.PendingPurchasesParams;
import com.android.billingclient.api.ProductDetails;
import com.android.billingclient.api.Purchase;
import com.android.billingclient.api.PurchasesUpdatedListener;
import com.android.billingclient.api.QueryProductDetailsParams;
import com.android.billingclient.api.QueryPurchasesParams;

import java.util.ArrayList;
import java.util.Collections;
import java.util.HashSet;
import java.util.List;
import java.util.Set;

/**
 * Buying token packs with Google Play. The app never adds tokens itself: every purchase goes to
 * the Best AI server, which checks it with Google, adds the tokens once, and marks it used
 * ("consumed") so the pack can be bought again. Purchases that didn't reach the server (no
 * internet, app closed) are sent again the next time.
 */
final class Billing implements PurchasesUpdatedListener {

    /** A pack with Google Play's price in the user's currency. */
    static final class Offer {
        final Account.Pack pack;
        final String price;
        final ProductDetails details;
        final String offerToken;

        Offer(Account.Pack pack, String price, ProductDetails details, String offerToken) {
            this.pack = pack;
            this.price = price;
            this.details = details;
            this.offerToken = offerToken;
        }
    }

    interface Listener {
        /** The packs on sale (empty with a message when they can't be shown). Main thread. */
        void onOffers(List<Offer> offers, String problem);

        /** A purchase finished (or failed): a message for the user. Main thread. */
        void onPurchaseResult(String message, boolean tokensAdded);
    }

    private final Activity activity;
    private final Listener listener;
    private final Handler main = new Handler(Looper.getMainLooper());
    private final BillingClient client;
    private final Set<String> sending = Collections.synchronizedSet(new HashSet<>());
    private boolean connected;
    private Runnable whenConnected;

    Billing(Activity activity, Listener listener) {
        this.activity = activity;
        this.listener = listener;
        client = BillingClient.newBuilder(activity)
                .setListener(this)
                .enablePendingPurchases(PendingPurchasesParams.newBuilder().enableOneTimeProducts().build())
                .enableAutoServiceReconnection()
                .build();
    }

    /** Connects to Google Play, then sends any purchase the server hasn't confirmed yet. */
    void start() {
        connect(this::recoverPurchases);
    }

    void close() {
        client.endConnection();
        connected = false;
    }

    private void connect(Runnable then) {
        if (connected) {
            then.run();
            return;
        }
        whenConnected = then;
        client.startConnection(new BillingClientStateListener() {
            @Override
            public void onBillingSetupFinished(BillingResult result) {
                main.post(() -> {
                    if (result.getResponseCode() == BillingClient.BillingResponseCode.OK) {
                        connected = true;
                        Runnable next = whenConnected;
                        whenConnected = null;
                        if (next != null) {
                            next.run();
                        }
                    } else {
                        listener.onOffers(new ArrayList<>(), "Google Play isn't available on this phone right now ("
                                + result.getDebugMessage() + ").");
                    }
                });
            }

            @Override
            public void onBillingServiceDisconnected() {
                main.post(() -> connected = false);
            }
        });
    }

    /** Looks up the packs (from the Best AI server) in Google Play, with prices. */
    void loadOffers(List<Account.Pack> packs) {
        if (packs.isEmpty()) {
            listener.onOffers(new ArrayList<>(), "No token packs are on sale right now.");
            return;
        }
        connect(() -> {
            List<QueryProductDetailsParams.Product> products = new ArrayList<>();
            for (Account.Pack pack : packs) {
                products.add(QueryProductDetailsParams.Product.newBuilder()
                        .setProductId(pack.productId)
                        .setProductType(BillingClient.ProductType.INAPP)
                        .build());
            }
            QueryProductDetailsParams params = QueryProductDetailsParams.newBuilder().setProductList(products).build();
            client.queryProductDetailsAsync(params, (result, found) -> {
                List<Offer> offers = new ArrayList<>();
                if (result.getResponseCode() == BillingClient.BillingResponseCode.OK && found != null) {
                    for (Account.Pack pack : packs) {
                        for (ProductDetails details : found.getProductDetailsList()) {
                            if (details.getProductId().equals(pack.productId)) {
                                Offer offer = offerFor(pack, details);
                                if (offer != null) {
                                    offers.add(offer);
                                }
                            }
                        }
                    }
                }
                String problem = offers.isEmpty() ? (result.getResponseCode() == BillingClient.BillingResponseCode.OK
                        ? "The token packs aren't available in Google Play yet."
                        : "Couldn't load the prices from Google Play (" + result.getDebugMessage() + ").") : null;
                main.post(() -> listener.onOffers(offers, problem));
            });
        });
    }

    private static Offer offerFor(Account.Pack pack, ProductDetails details) {
        List<ProductDetails.OneTimePurchaseOfferDetails> list = details.getOneTimePurchaseOfferDetailsList();
        if (list != null && !list.isEmpty()) {
            ProductDetails.OneTimePurchaseOfferDetails offer = list.get(0);
            return new Offer(pack, offer.getFormattedPrice(), details, offer.getOfferToken());
        }
        ProductDetails.OneTimePurchaseOfferDetails offer = details.getOneTimePurchaseOfferDetails();
        return offer == null ? null : new Offer(pack, offer.getFormattedPrice(), details, null);
    }

    /** Opens Google Play's payment sheet for a pack, tied to the signed-in Best AI account. */
    void buy(Offer offer, String accountRef) {
        BillingFlowParams.ProductDetailsParams.Builder product = BillingFlowParams.ProductDetailsParams.newBuilder()
                .setProductDetails(offer.details);
        if (offer.offerToken != null && !offer.offerToken.isEmpty()) {
            product.setOfferToken(offer.offerToken);
        }
        List<BillingFlowParams.ProductDetailsParams> list = new ArrayList<>();
        list.add(product.build());
        BillingFlowParams params = BillingFlowParams.newBuilder()
                .setProductDetailsParamsList(list)
                .setObfuscatedAccountId(accountRef)   // the server checks the purchase is for this account
                .build();
        BillingResult result = client.launchBillingFlow(activity, params);
        if (result.getResponseCode() != BillingClient.BillingResponseCode.OK) {
            listener.onPurchaseResult("Google Play couldn't start the purchase (" + result.getDebugMessage() + ").",
                    false);
        }
    }

    @Override
    public void onPurchasesUpdated(BillingResult result, List<Purchase> purchases) {
        int code = result.getResponseCode();
        if (code == BillingClient.BillingResponseCode.OK && purchases != null) {
            for (Purchase purchase : purchases) {
                handle(purchase, true);
            }
        } else if (code == BillingClient.BillingResponseCode.USER_CANCELED) {
            main.post(() -> listener.onPurchaseResult("Purchase cancelled.", false));
        } else if (code == BillingClient.BillingResponseCode.ITEM_ALREADY_OWNED) {
            recoverPurchases();   // an earlier purchase wasn't finished: finish it now
        } else {
            main.post(() -> listener.onPurchaseResult("The purchase didn't go through (" + result.getDebugMessage()
                    + ").", false));
        }
    }

    /** Purchases Google Play knows about that weren't used up yet: send them to the server. */
    private void recoverPurchases() {
        connect(() -> client.queryPurchasesAsync(
                QueryPurchasesParams.newBuilder().setProductType(BillingClient.ProductType.INAPP).build(),
                (result, purchases) -> {
                    if (result.getResponseCode() == BillingClient.BillingResponseCode.OK && purchases != null) {
                        for (Purchase purchase : purchases) {
                            handle(purchase, false);
                        }
                    }
                }));
    }

    private void handle(Purchase purchase, boolean justBought) {
        if (purchase.getPurchaseState() == Purchase.PurchaseState.PENDING) {
            if (justBought) {
                main.post(() -> listener.onPurchaseResult("Your payment is being processed. The tokens are added as "
                        + "soon as Google Play confirms it.", false));
            }
            return;
        }
        if (purchase.getPurchaseState() != Purchase.PurchaseState.PURCHASED || purchase.getProducts().isEmpty()) {
            return;
        }
        String token = purchase.getPurchaseToken();
        if (!sending.add(token)) {
            return;   // already on its way
        }
        String productId = purchase.getProducts().get(0);
        new Thread(() -> {
            try {
                long added = Account.sendPurchase(activity.getApplicationContext(), productId, token);
                if (added > 0) {
                    main.post(() -> listener.onPurchaseResult("✓ " + Account.formatTokens(added)
                            + " tokens added. Thank you!", true));
                } else if (justBought) {
                    main.post(() -> listener.onPurchaseResult("✓ Your tokens are already added.", true));
                }
            } catch (TranslateException e) {
                if (justBought) {   // (an older purchase that still can't be added is tried again quietly)
                    main.post(() -> listener.onPurchaseResult(e.getMessage()
                            + (e.fatal ? "" : " It's tried again next time you open the app."), false));
                }
            } finally {
                sending.remove(token);
            }
        }, "purchase").start();
    }
}
