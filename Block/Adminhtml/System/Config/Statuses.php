<?php
/**
 * SMCstylus_Rma – Statuses table in the settings (fixed rows).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Block\Adminhtml\System\Config;

use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\StatusPresenter;

class Statuses extends Field
{
    /** @var StatusPresenter */
    private StatusPresenter $presenter;

    public function __construct(Context $context, StatusPresenter $presenter, array $data = [])
    {
        parent::__construct($context, $data);
        $this->presenter = $presenter;
    }

    /**
     * @inheritdoc
     */
    protected function _getElementHtml(AbstractElement $element)
    {
        $value = $element->getValue();
        $rows = is_array($value) ? $value : (is_string($value) ? (json_decode($value, true) ?: []) : []);
        $name = $element->getName();
        $off = $element->getDisabled() ? ' disabled="disabled"' : '';
        $h = '<table class="admin__table-secondary"><thead><tr><th>' . $this->escapeHtml(__('Status')) . '</th><th>'
            . $this->escapeHtml(__('Label (empty = default)')) . '</th><th>' . $this->escapeHtml(__('Colour')) . '</th><th>'
            . $this->escapeHtml(__('Email the customer')) . '</th></tr></thead><tbody>';
        foreach (Config::STATUSES as $code) {
            $row = is_array($rows[$code] ?? null) ? $rows[$code] : [];
            $colour = (string)($row['colour'] ?? '');
            $colour = preg_match('/^#[0-9a-f]{6}$/i', $colour) ? $colour : StatusPresenter::FALLBACK_COLOUR;
            $n = $this->escapeHtmlAttr($name . '[' . $code . ']');
            $h .= '<tr><td>' . $this->escapeHtml($this->presenter->defaultLabel($code)) . '</td>'
                . '<td><input type="text" class="input-text" maxlength="100" name="' . $n . '[label]" value="'
                . $this->escapeHtmlAttr((string)($row['label'] ?? '')) . '" placeholder="'
                . $this->escapeHtmlAttr($this->presenter->defaultLabel($code)) . '"' . $off . '></td>'
                . '<td><input type="color" name="' . $n . '[colour]" value="' . $this->escapeHtmlAttr($colour) . '"' . $off . '></td>'
                . '<td><input type="hidden" name="' . $n . '[notify]" value="0"' . $off . '>'
                . '<input type="checkbox" name="' . $n . '[notify]" value="1"' . (!empty($row['notify']) ? ' checked="checked"' : '') . $off . '></td></tr>';
        }

        return $h . '</tbody></table>';
    }
}
