<?php
/**
 * SMCstylus_Rma – Dynamic rows field for the admin quick replies (code and text).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Block\Adminhtml\System\Config;

/**
 * Same storage as the code/label lists (CodeLabel backend): the "label" column holds the reply text.
 */
class QuickReplies extends CodeLabel
{
    /**
     * @inheritdoc
     */
    protected function _prepareToRender()
    {
        $this->addColumn('code', ['label' => __('Code'), 'class' => 'required-entry', 'style' => 'width:140px']);
        $this->addColumn('label', ['label' => __('Reply text'), 'class' => 'required-entry', 'style' => 'width:480px']);
        $this->_addAfter = false;
        $this->_addButtonLabel = __('Add row');
    }
}
