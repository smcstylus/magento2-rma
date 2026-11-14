<?php
/**
 * SMCstylus_Rma – Storefront URL keys for each store view (Settings > Storefront URLs).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * The pages a shopper sees get the URL keys of the store view: /<base>/<page>.
 * Form posts, downloads and other actions keep /smcrma/..., which also keeps working for every page.
 */
class UrlMap
{
    public const FRONT_NAME = 'smcrma';
    private const PATH = 'smc_rma/urls/';
    private const KEY = '/^[a-z0-9][a-z0-9-]*$/';

    /** controller/action => setting under smc_rma/urls/ ('' = the base page itself) */
    public const PAGES = [
        'requests/index' => '',
        'account/index' => 'account',
        'account/create' => 'account_create',
        'account/view' => 'account_view',
        'guest/lookup' => 'guest',
        'guest/create' => 'guest_create',
        'request/view' => 'request',
        'withdrawal/confirm' => 'withdrawal',
    ];

    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;

    /** @var array<string, array<string, string>> keys per store, per controller/action */
    private array $keys = [];

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * The localized path of a page ("retururi/fara-cont"), or null when the route is not a page.
     *
     * @param string $route controller/action
     * @param int|null $storeId
     * @return string|null
     */
    public function pathFor(string $route, ?int $storeId = null): ?string
    {
        $keys = $this->keys($storeId);
        if (!isset($keys[$route])) {
            return null;
        }
        return $keys[$route] === '' ? $keys['base'] : $keys['base'] . '/' . $keys[$route];
    }

    /**
     * The controller/action a localized path names, plus the path parameters after it.
     *
     * @param string $path request path without the leading slash
     * @param int|null $storeId
     * @return array{0: string, 1: string}|null [controller/action, rest]
     */
    public function match(string $path, ?int $storeId = null): ?array
    {
        $parts = explode('/', trim($path, '/'), 3);
        $keys = $this->keys($storeId);
        if ($parts[0] !== $keys['base']) {
            return null;
        }
        if (!isset($parts[1]) || $parts[1] === '') {
            return ['requests/index', ''];
        }
        // ponytail: two pages with the same key in one store view: the first one in PAGES wins
        foreach (self::PAGES as $route => $field) {
            if ($field !== '' && $keys[$route] === $parts[1]) {
                return [$route, $parts[2] ?? ''];
            }
        }
        return null;
    }

    /**
     * Rewrites a generated /smcrma/<controller>/<action>/... link to the store view's URL keys.
     *
     * @param string $url
     * @param int|null $storeId
     * @return string
     */
    public function localize(string $url, ?int $storeId = null): string
    {
        $needle = '/' . self::FRONT_NAME . '/';
        $pos = strpos($url, $needle);
        if ($pos === false) {
            return $url;
        }
        $tail = substr($url, $pos + strlen($needle));
        $cut = strcspn($tail, '?#');
        $segments = array_values(array_filter(explode('/', substr($tail, 0, $cut)), 'strlen'));
        if (!$segments) {
            return $url;
        }
        $path = $this->pathFor(strtolower($segments[0]) . '/' . strtolower($segments[1] ?? 'index'), $storeId);
        if ($path === null) {
            return $url;
        }
        $params = implode('/', array_slice($segments, 2));
        return substr($url, 0, $pos + 1) . $path . '/' . ($params !== '' ? $params . '/' : '') . substr($tail, $cut);
    }

    /**
     * @param int|null $storeId
     * @return array<string, string> 'base' plus one key per page
     */
    private function keys(?int $storeId): array
    {
        $cacheKey = (string)$storeId;
        if (!isset($this->keys[$cacheKey])) {
            $keys = ['base' => $this->key('base', $storeId) ?? 'returns'];
            foreach (self::PAGES as $route => $field) {
                $keys[$route] = $field === '' ? '' : ($this->key($field, $storeId) ?? str_replace('_', '-', $field));
            }
            $this->keys[$cacheKey] = $keys;
        }
        return $this->keys[$cacheKey];
    }

    /**
     * A valid URL key from the settings, or null (an invalid key falls back to the built-in path).
     *
     * @param string $field
     * @param int|null $storeId
     * @return string|null
     */
    private function key(string $field, ?int $storeId): ?string
    {
        $value = strtolower(trim((string)$this->scopeConfig->getValue(self::PATH . $field, ScopeInterface::SCOPE_STORE, $storeId), " /"));
        return preg_match(self::KEY, $value) ? $value : null;
    }
}
