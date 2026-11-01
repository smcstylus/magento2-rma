<?php
/**
 * SMCstylus_Rma – Quick filter links above the requests grid.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Block\Adminhtml\Request;

use Magento\Backend\Block\Template;

class Quick extends Template
{
    /**
     * @return array<string,string> quick filter => label, the first is the default view
     */
    public function links(): array
    {
        return [
            'open' => (string)__('Open'),
            'pending' => (string)__('Pending'),
            'archived' => (string)__('Archived'),
            'all' => (string)__('All'),
        ];
    }

    public function current(): string
    {
        $q = (string)$this->getRequest()->getParam('quick', 'open');

        return isset($this->links()[$q]) ? $q : 'open';
    }

    public function linkUrl(string $quick): string
    {
        return $this->getUrl('smcrma/request/index', $quick === 'open' ? [] : ['quick' => $quick]);
    }
}
