<?php
/**
 * SMCstylus_Rma – Router for the localized storefront URLs (/<base>/<page>).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Controller;

use Magento\Framework\App\Action\Forward;
use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\RouterInterface;
use Magento\Framework\Url;
use SMCstylus\Rma\Model\UrlMap;

/** Maps /<base>/<page>/... of the current store view onto smcrma/<controller>/<action>/...; other paths pass through. */
class Router implements RouterInterface
{
    /** @var ActionFactory */
    private ActionFactory $actionFactory;

    /** @var UrlMap */
    private UrlMap $urlMap;

    /**
     * @param ActionFactory $actionFactory
     * @param UrlMap $urlMap
     */
    public function __construct(ActionFactory $actionFactory, UrlMap $urlMap)
    {
        $this->actionFactory = $actionFactory;
        $this->urlMap = $urlMap;
    }

    /**
     * @param RequestInterface $request
     * @return ActionInterface|null
     */
    public function match(RequestInterface $request): ?ActionInterface
    {
        $identifier = trim((string)$request->getPathInfo(), '/');
        $found = $identifier === '' ? null : $this->urlMap->match($identifier);
        if ($found === null) {
            return null;
        }
        [$route, $rest] = $found;
        [$controller, $action] = explode('/', $route);
        $request->setModuleName(UrlMap::FRONT_NAME)
            ->setControllerName($controller)
            ->setActionName($action)
            ->setAlias(Url::REWRITE_REQUEST_PATH_ALIAS, $identifier)
            ->setPathInfo('/' . UrlMap::FRONT_NAME . '/' . $route . ($rest !== '' ? '/' . $rest : ''));

        return $this->actionFactory->create(Forward::class);
    }
}
