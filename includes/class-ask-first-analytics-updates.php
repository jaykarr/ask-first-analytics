<?php
/**
 * Verified updates from this plugin's GitHub releases.
 *
 * @package AskFirstAnalytics
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * Offers only the packaged ZIP attached to the latest release. Tags, branches
 * and GitHub's automatic source archives are never treated as updates.
 */
final class Ask_First_Analytics_Updates
{
    private const REPOSITORY = 'https://github.com/jaykarr/ask-first-analytics/';
    private const ASSET = 'ask-first-analytics-\d+\.\d+\.\d+\.zip';

    /**
     * Base64 Ed25519 public key for release signatures (see bin/sign-release.php).
     * While it is empty only the published checksum is verified, which detects a
     * damaged download but not a compromised GitHub account.
     */
    private const PUBLIC_KEY = '';

    public static function register_hooks(): void
    {
        $library = ASK_FIRST_ANALYTICS_DIR . 'lib/plugin-update-checker/plugin-update-checker.php';

        if (! file_exists($library)) {
            return;
        }

        require_once $library;
        $checker = YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
            self::REPOSITORY,
            ASK_FIRST_ANALYTICS_FILE,
            'ask-first-analytics'
        );
        $checker->getVcsApi()->enableReleaseAssets(
            '/^' . self::ASSET . '$/',
            YahnisElsts\PluginUpdateChecker\v5p7\Vcs\Api::REQUIRE_RELEASE_ASSETS
        );
        $checker->addFilter('vcs_update_detection_strategies', [self::class, 'only_releases']);
        add_filter('upgrader_pre_download', [self::class, 'verified_download'], 10, 4);
    }

    /** @param array<string, callable> $strategies @return array<string, callable> */
    public static function only_releases(array $strategies): array
    {
        return array_intersect_key($strategies, ['latest_release' => true]);
    }

    /**
     * Downloads this plugin's package and refuses it unless it verifies.
     *
     * @param mixed $reply
     * @param mixed $upgrader
     * @return mixed Path to the verified file, an error, or the untouched reply for other packages.
     */
    public static function verified_download(mixed $reply, mixed $package, mixed $upgrader = null, mixed $extra = []): mixed
    {
        if (false !== $reply || ! is_string($package) || ! is_array($extra)
            || plugin_basename(ASK_FIRST_ANALYTICS_FILE) !== ($extra['plugin'] ?? '')) {
            return $reply;
        }

        if (1 !== preg_match('#^' . preg_quote(self::REPOSITORY, '#') . 'releases/download/[^/?\#]+/' . self::ASSET . '$#', $package)) {
            return self::error(__('The update did not come from an Ask First Analytics release.', 'ask-first-analytics'));
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        $file = download_url($package, 300);

        if (is_wp_error($file)) {
            return $file;
        }

        $verified = self::matches($file, self::fetch($package . '.sha256'), '' === self::PUBLIC_KEY ? '' : self::fetch($package . '.sig'), self::PUBLIC_KEY);

        if (! $verified) {
            wp_delete_file($file);
            return self::error(__('The Ask First Analytics update could not be verified, so it was not installed.', 'ask-first-analytics'));
        }

        return $file;
    }

    public static function matches(string $file, string $checksum, string $signature, string $public_key): bool
    {
        $expected = strtolower(substr(trim($checksum), 0, 64));

        if (1 !== preg_match('/^[a-f0-9]{64}$/', $expected) || ! hash_equals($expected, (string) hash_file('sha256', $file))) {
            return false;
        }
        if ('' === $public_key) {
            return true;
        }

        $key = base64_decode($public_key, true);
        $signature = base64_decode(trim($signature), true);

        return is_string($key) && SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES === strlen($key)
            && is_string($signature) && SODIUM_CRYPTO_SIGN_BYTES === strlen($signature)
            // The checksum above binds the signed text to this exact file.
            && sodium_crypto_sign_verify_detached($signature, 'ask-first-analytics:' . $expected, $key);
    }

    private static function fetch(string $url): string
    {
        $response = wp_safe_remote_get($url, ['timeout' => 15, 'limit_response_size' => 4096]);

        return ! is_wp_error($response) && 200 === (int) wp_remote_retrieve_response_code($response)
            ? (string) wp_remote_retrieve_body($response) : '';
    }

    private static function error(string $message): WP_Error
    {
        return new WP_Error('ask_first_analytics_update', $message);
    }
}
