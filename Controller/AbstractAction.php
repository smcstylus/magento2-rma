<?php
/**
 * SMCstylus_Rma – Base of every storefront action: the module switch and the 404 answer.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Controller;

use Magento\Framework\App\Action\Context;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\Page;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\Rma\Model\Access;
use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\Request;

/**
 * Disabled for the current store = every action is a 404 (the switch stops the routes, not only the links).
 * Every ownership miss is a 404 too, never a 403.
 */
abstract class AbstractAction implements ActionInterface
{
    /** @var Context */
    protected Context $context;

    /** @var Access */
    protected Access $access;

    /** @var Config */
    protected Config $config;

    /** @var StoreManagerInterface */
    protected StoreManagerInterface $storeManager;

    public function __construct(Context $context, Access $access, Config $config, StoreManagerInterface $storeManager)
    {
        $this->context = $context;
        $this->access = $access;
        $this->config = $config;
        $this->storeManager = $storeManager;
    }

    /**
     * @return ResultInterface
     */
    final public function execute()
    {
        if (!$this->config->isEnabled((int)$this->storeManager->getStore()->getId())) {
            return $this->notFound();
        }

        return $this->run();
    }

    /**
     * @return ResultInterface
     */
    abstract protected function run(): ResultInterface;

    protected function notFound(): ResultInterface
    {
        return $this->context->getResultFactory()->create(ResultFactory::TYPE_FORWARD)->forward('noroute');
    }

    protected function redirect(string $path, array $query = []): ResultInterface
    {
        return $this->context->getResultFactory()->create(ResultFactory::TYPE_REDIRECT)
            ->setPath($path, $query ? ['_query' => $query] : []);
    }

    /**
     * @param string $title
     * @param array $data set on the main block (smcrma.main)
     * @param string|null $handle extra layout handle (a POST that shows another action's page)
     * @return Page
     */
    protected function page(string $title, array $data = [], ?string $handle = null): Page
    {
        /** @var Page $page */
        $page = $this->context->getResultFactory()->create(ResultFactory::TYPE_PAGE);
        $handle && $page->addHandle($handle);
        $page->getConfig()->getTitle()->set($title);
        $block = $page->getLayout()->getBlock('smcrma.main');
        $block && $block->addData($data);

        return $page;
    }

    /**
     * The logged-in customer, or a redirect to the login page that comes back here.
     *
     * @return ResultInterface|null null = logged in
     */
    protected function requireLogin(): ?ResultInterface
    {
        if ($this->access->customerId() !== null) {
            return null;
        }
        $this->access->returnAfterLogin($this->context->getUrl()->getCurrentUrl());

        return $this->redirect('customer/account/login');
    }

    /**
     * @param string $name a posted list of ids (lines[])
     * @return int[] positive ids, each once
     */
    protected function ids(string $name): array
    {
        $value = $this->context->getRequest()->getParam($name);

        return is_array($value) ? array_values(array_unique(array_filter(array_map('intval', $value), fn (int $id) => $id > 0))) : [];
    }

    /**
     * @param Request $request one the visitor owns
     * @return array{0: string, 1: int|null, 2: string} customer|guest, customer id, name
     */
    protected function actor(Request $request): array
    {
        $id = $this->access->customerId();
        $owner = $id !== null && (int)$request->getData('customer_id') === $id;

        return [$owner ? 'customer' : 'guest', $owner ? $id : null, (string)$request->getData('customer_name')];
    }

    /**
     * Back to the request page the visitor came from: the account page for its owner, else the guest page.
     */
    protected function backTo(Request $request): ResultInterface
    {
        return $this->redirect($this->actor($request)[0] === 'customer' ? 'smcrma/account/view' : 'smcrma/request/view', ['id' => $request->getIncrement()]);
    }

    protected function param(string $name): string
    {
        $value = $this->context->getRequest()->getParam($name);

        return is_string($value) ? trim($value) : '';
    }
}
