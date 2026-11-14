<?php
/**
 * SMCstylus_Rma – Gives every storefront link to a return page the URL keys of its store view.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Plugin;

use Magento\Backend\Model\Url as BackendUrl;
use Magento\Framework\Url;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\Rma\Model\UrlMap;

/** Global (not frontend only): emails sent from the admin and from cron carry storefront links too. */
class LocalizedUrl
{
    /** @var UrlMap */
    private UrlMap $urlMap;

    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;

    /**
     * @param UrlMap $urlMap
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(UrlMap $urlMap, StoreManagerInterface $storeManager)
    {
        $this->urlMap = $urlMap;
        $this->storeManager = $storeManager;
    }

    /**
     * @param Url $subject
     * @param string $result
     * @param string|null $routePath
     * @param array|null $routeParams
     * @return string
     */
    public function afterGetUrl(Url $subject, $result, $routePath = null, $routeParams = null)
    {
        if (!is_string($result) || $subject instanceof BackendUrl || strpos($result, '/' . UrlMap::FRONT_NAME . '/') === false) {
            return $result;
        }
        // the store of the link: the _scope parameter (emails), else the scope set on the URL model, else the current store
        $scope = $routeParams['_scope'] ?? $subject->getData('scope');
        return $this->urlMap->localize($result, $scope !== null ? (int)$this->storeManager->getStore($scope)->getId() : null);
    }
}
