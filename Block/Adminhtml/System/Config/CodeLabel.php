<?php
/**
 * SMCstylus_Rma – Dynamic rows field (code and label).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Block\Adminhtml\System\Config;

use Magento\Config\Block\System\Config\Form\Field\FieldArray\AbstractFieldArray;
use Magento\Framework\Data\Form\Element\AbstractElement;

class CodeLabel extends AbstractFieldArray
{
    /**
     * The renderer is a singleton and its default HTML id is uniqid(), which can repeat within one request;
     * equal ids make the lists share one JavaScript row object, so one list overwrote the others. One id per field.
     *
     * @inheritdoc
     */
    protected function _getElementHtml(AbstractElement $element)
    {
        $this->setHtmlId('_' . $element->getHtmlId());

        return parent::_getElementHtml($element);
    }

    /**
     * @inheritdoc
     */
    protected function _prepareToRender()
    {
        $this->addColumn('code', ['label' => __('Code'), 'class' => 'required-entry', 'style' => 'width:160px']);
        $this->addColumn('label', ['label' => __('Label'), 'class' => 'required-entry', 'style' => 'width:320px']);
        $this->_addAfter = false;
        $this->_addButtonLabel = __('Add row');
    }
}
