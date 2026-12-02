<?php
declare(strict_types=1);

/**
 * A small WebSocket client (RFC 6455), used to reach OpenAI's realtime voice model.
 * Text messages only; answers pings; certificates are always checked for wss://.
 */
final class WebSocketClient
{
    private const GUID = '258EAFA5-E914-47DA-95CA-C5AB0DC85B11';
    private const MAX_MESSAGE = 16 * 1024 * 1024;

    /** @var resource */
    private $stream;
    private string $buffer = '';
    private bool $closed = false;

    private function __construct($stream, string $leftover)
    {
        $this->stream = $stream;
        $this->buffer = $leftover;
    }

    /**
     * @param string[] $headers e.g. ['Authorization: Bearer …']
     * @throws RuntimeException with the HTTP status in the code when the server refuses
     */
    public static function connect(string $url, array $headers, float $timeout = 15): self
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['wss', 'ws'], true) || empty($parts['host'])) {
            throw new RuntimeException('Not a WebSocket address.');
        }
        $host = (string) $parts['host'];
        $port = (int) ($parts['port'] ?? ($scheme === 'wss' ? 443 : 80));
        $path = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
        $context = stream_context_create(['ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'peer_name' => $host,
            'SNI_enabled' => true,
        ]]);
        $transport = $scheme === 'wss' ? 'tls' : 'tcp';
        $stream = @stream_socket_client("$transport://$host:$port", $errno, $error, $timeout,
            STREAM_CLIENT_CONNECT, $context);
        if ($stream === false) {
            throw new RuntimeException("Couldn't connect to $host ($error).");
        }
        $key = base64_encode(random_bytes(16));
        $request = "GET $path HTTP/1.1\r\nHost: $host\r\nUpgrade: websocket\r\nConnection: Upgrade\r\n"
            . "Sec-WebSocket-Key: $key\r\nSec-WebSocket-Version: 13\r\n";
        foreach ($headers as $header) {
            $request .= str_replace(["\r", "\n"], '', $header) . "\r\n";
        }
        $client = new self($stream, '');
        $client->writeAll($request . "\r\n");

        $deadline = microtime(true) + $timeout;
        $response = '';
        while (!str_contains($response, "\r\n\r\n")) {
            if (strlen($response) > 32768) {
                throw new RuntimeException('The WebSocket answer was too long.');
            }
            $response .= $client->readSome($deadline);
        }
        [$head, $rest] = explode("\r\n\r\n", $response, 2);
        $lines = explode("\r\n", $head);
        if (!preg_match('#^HTTP/\S+\s+(\d{3})#', $lines[0], $match)) {
            throw new RuntimeException('Not a WebSocket answer.');
        }
        $status = (int) $match[1];
        if ($status !== 101) {
            // Read a little of the error body (it says why), then give up.
            $body = $rest;
            $end = microtime(true) + 2;
            while (strlen($body) < 4000 && !feof($stream) && microtime(true) < $end) {
                try {
                    $body .= $client->readSome($end);
                } catch (RuntimeException) {
                    break;
                }
            }
            fclose($stream);
            throw new RuntimeException(substr($body, 0, 4000), $status);
        }
        $accept = '';
        foreach ($lines as $line) {
            if (stripos($line, 'Sec-WebSocket-Accept:') === 0) {
                $accept = trim(substr($line, 21));
            }
        }
        if (!hash_equals(base64_encode(sha1($key . self::GUID, true)), $accept)) {
            fclose($stream);
            throw new RuntimeException('The WebSocket handshake didn\'t match.');
        }
        $client->buffer = $rest;
        return $client;
    }

    public function sendText(string $text): void
    {
        $this->sendFrame(0x1, $text);
    }

    /**
     * The next text message, or null when the server closed the connection.
     *
     * @throws RuntimeException on timeout or a broken connection
     */
    public function receive(float $timeoutSeconds): ?string
    {
        $deadline = microtime(true) + $timeoutSeconds;
        $message = '';
        while (true) {
            if ($this->closed) {
                return null;
            }
            $head = $this->read(2, $deadline);
            $fin = (ord($head[0]) & 0x80) !== 0;
            $opcode = ord($head[0]) & 0x0F;
            $masked = (ord($head[1]) & 0x80) !== 0;
            $length = ord($head[1]) & 0x7F;
            if ($length === 126) {
                $length = unpack('n', $this->read(2, $deadline))[1];
            } elseif ($length === 127) {
                $parts = unpack('N2', $this->read(8, $deadline));
                $length = ($parts[1] << 32) | $parts[2];
            }
            if ($length > self::MAX_MESSAGE) {
                throw new RuntimeException('WebSocket message too large.');
            }
            $mask = $masked ? $this->read(4, $deadline) : '';
            $payload = $length > 0 ? $this->read($length, $deadline) : '';
            if ($masked) {
                $payload = $payload ^ substr(str_repeat($mask, intdiv($length, 4) + 1), 0, $length);
            }
            switch ($opcode) {
                case 0x9:   // ping
                    $this->sendFrame(0xA, $payload);
                    break;
                case 0xA:   // pong
                    break;
                case 0x8:   // close
                    $this->closed = true;
                    try {
                        $this->sendFrame(0x8, substr($payload, 0, 2));
                    } catch (RuntimeException) {
                        // already gone
                    }
                    return null;
                case 0x0:
                case 0x1:
                case 0x2:
                    $message .= $payload;
                    if (strlen($message) > self::MAX_MESSAGE) {
                        throw new RuntimeException('WebSocket message too large.');
                    }
                    if ($fin) {
                        return $message;
                    }
                    break;
                default:
                    throw new RuntimeException('Unknown WebSocket frame.');
            }
        }
    }

    public function close(): void
    {
        if (!$this->closed) {
            $this->closed = true;
            try {
                $this->sendFrame(0x8, pack('n', 1000));
            } catch (RuntimeException) {
                // ignore
            }
        }
        if (is_resource($this->stream)) {
            fclose($this->stream);
        }
    }

    private function sendFrame(int $opcode, string $payload): void
    {
        $length = strlen($payload);
        $frame = chr(0x80 | $opcode);
        if ($length < 126) {
            $frame .= chr(0x80 | $length);
        } elseif ($length < 65536) {
            $frame .= chr(0x80 | 126) . pack('n', $length);
        } else {
            $frame .= chr(0x80 | 127) . pack('NN', intdiv($length, 4294967296), $length % 4294967296);
        }
        $mask = random_bytes(4);   // clients must mask what they send
        $frame .= $mask . ($payload ^ substr(str_repeat($mask, intdiv($length, 4) + 1), 0, $length));
        $this->writeAll($frame);
    }

    private function writeAll(string $data): void
    {
        $offset = 0;
        $length = strlen($data);
        while ($offset < $length) {
            $written = @fwrite($this->stream, substr($data, $offset));
            if ($written === false || $written === 0) {
                throw new RuntimeException('The WebSocket connection broke while sending.');
            }
            $offset += $written;
        }
    }

    private function read(int $count, float $deadline): string
    {
        while (strlen($this->buffer) < $count) {
            $this->buffer .= $this->readSome($deadline);
        }
        $data = substr($this->buffer, 0, $count);
        $this->buffer = (string) substr($this->buffer, $count);
        return $data;
    }

    private function readSome(float $deadline): string
    {
        $left = $deadline - microtime(true);
        if ($left <= 0) {
            throw new RuntimeException('The WebSocket server stopped answering.');
        }
        stream_set_timeout($this->stream, (int) floor($left), (int) (($left - floor($left)) * 1_000_000));
        $data = @fread($this->stream, 65536);
        if ($data === false || $data === '') {
            $meta = stream_get_meta_data($this->stream);
            if (!empty($meta['timed_out'])) {
                throw new RuntimeException('The WebSocket server stopped answering.');
            }
            if (feof($this->stream)) {
                throw new RuntimeException('The WebSocket connection closed.');
            }
            return '';
        }
        return $data;
    }
}
