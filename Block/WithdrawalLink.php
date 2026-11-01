<?php
/**
 * SMCstylus_Rma – Footer link "Withdraw from contract here" (legal, every store, leads to the guest lookup).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Block;

use Magento\Framework\View\Element\Html\Link;
use Magento\Framework\View\Element\Template\Context;
use SMCstylus\Rma\Model\Config;

/**
 * Same HTML for every visitor of a store (label in the store's language, fixed URL), so it is cached with the
 * page. Also usable in a CMS block: {{block class="SMCstylus\Rma\Block\WithdrawalLink"}}.
 */
class WithdrawalLink extends Link
{
    /** @var Config */
    private Config $config;

    public function __construct(Context $context, Config $config, array $data = [])
    {
        parent::__construct($context, $data);
        $this->config = $config;
    }

    public function getLabel()
    {
        return $this->getData('label') ?: __('Withdraw from contract here');
    }

    public function getPath()
    {
        return $this->getData('path') ?: 'smcrma/guest/lookup';
    }

    protected function _toHtml()
    {
        return $this->config->isEnabled((int)$this->_storeManager->getStore()->getId()) ? parent::_toHtml() : '';
    }
}
