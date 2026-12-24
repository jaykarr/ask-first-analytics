#!/usr/bin/env php
<?php
/**
 * Release signing.
 *
 *   php bin/sign-release.php generate /secure/place/afa-release.key
 *   php bin/sign-release.php sign /secure/place/afa-release.key artifacts/ask-first-analytics-X.Y.Z.zip
 *
 * "generate" prints the public key for Ask_First_Analytics_Updates::PUBLIC_KEY.
 * Keep the key file out of this repository; without it no future update can be signed.
 */

declare(strict_types=1);

[, $command, $key_file, $zip] = array_pad($argv, 4, '');

if ('generate' === $command && '' !== $key_file) {
    if (file_exists($key_file) || str_starts_with((string) realpath(dirname($key_file)), dirname(__DIR__))) {
        fwrite(STDERR, "Choose a new file outside this repository.\n");
        exit(1);
    }
    $pair = sodium_crypto_sign_keypair();
    umask(0077);
    file_put_contents($key_file, base64_encode(sodium_crypto_sign_secretkey($pair)) . "\n");
    echo 'Public key: ', base64_encode(sodium_crypto_sign_publickey($pair)), "\n";
    exit(0);
}

if ('sign' === $command && is_readable($key_file) && is_readable($zip)) {
    $secret = base64_decode(trim((string) file_get_contents($key_file)), true);
    if (! is_string($secret) || SODIUM_CRYPTO_SIGN_SECRETKEYBYTES !== strlen($secret)) {
        fwrite(STDERR, "The key file is not valid.\n");
        exit(1);
    }
    $message = 'ask-first-analytics:' . hash_file('sha256', $zip);
    file_put_contents($zip . '.sig', base64_encode(sodium_crypto_sign_detached($message, $secret)) . "\n");
    echo $zip, ".sig\n";
    exit(0);
}

fwrite(STDERR, "Usage: sign-release.php generate KEY_FILE | sign KEY_FILE ZIP\n");
exit(1);
