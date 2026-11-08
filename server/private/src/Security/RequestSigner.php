<?php
declare(strict_types=1);

namespace BlackBox\Server\Security;

/**
 * Request signatures. The app signs
 *
 *   BLACKBOX-V1\n{METHOD}\n{request URI as sent}\n{unix timestamp}\n{nonce}\n{sha256 hex of body}
 *
 * with its ECDSA P-256 private key (SHA-256, DER signature) and sends the headers
 * X-BB-App, X-BB-Timestamp, X-BB-Nonce and X-BB-Signature (base64).
 */
final class RequestSigner
{
    public const MAX_SKEW_SECONDS = 300;

    public static function canonical(string $method, string $uri, string $timestamp, string $nonce, string $body): string
    {
        return "BLACKBOX-V1\n" . strtoupper($method) . "\n" . $uri . "\n" . $timestamp . "\n" . $nonce . "\n" . hash('sha256', $body);
    }

    /** Normalizes a public key sent as PEM or base64 DER (SubjectPublicKeyInfo); null unless it is an EC P-256 key. */
    public static function normalizePublicKey(string $key): ?string
    {
        $key = trim($key);
        if (!str_contains($key, '-----BEGIN')) {
            $der = base64_decode($key, true);
            if ($der === false || strlen($der) < 60 || strlen($der) > 200) {
                return null;
            }
            $key = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
        }
        $resource = openssl_pkey_get_public($key);
        if ($resource === false) {
            return null;
        }
        $details = openssl_pkey_get_details($resource);
        if (!is_array($details) || ($details['type'] ?? null) !== OPENSSL_KEYTYPE_EC
            || ($details['ec']['curve_name'] ?? '') !== 'prime256v1') {
            return null;
        }
        return $details['key'];
    }

    /** SHA-256 of the DER key, hex: a short, stable way to show which key an app uses. */
    public static function fingerprint(string $pem): string
    {
        $base64 = preg_replace('/-----[^-]+-----|\s+/', '', $pem) ?? '';
        return hash('sha256', base64_decode($base64));
    }

    public static function verify(string $pem, string $canonical, string $signatureBase64): bool
    {
        $signature = base64_decode($signatureBase64, true);
        if ($signature === false || $signature === '' || strlen($signature) > 80) {
            return false;
        }
        return openssl_verify($canonical, $signature, $pem, OPENSSL_ALGO_SHA256) === 1;
    }
}
