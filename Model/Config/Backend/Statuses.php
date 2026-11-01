<?php
/**
 * SMCstylus_Rma – Backend model for the status labels, colours and notify flags.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model\Config\Backend;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\Rma\Model\Config;

/**
 * Stored as JSON {code: {label, colour, notify}} for the six fixed status codes only.
 */
class Statuses extends Value
{
    public const MAX_LABEL = 100;

    /**
     * @inheritdoc
     */
    protected function _afterLoad()
    {
        $raw = $this->getValue();
        if (is_string($raw)) {
            $rows = json_decode($raw, true);
            $this->setValue(is_array($rows) ? $rows : []);
        }

        return parent::_afterLoad();
    }

    /**
     * @inheritdoc
     */
    public function beforeSave()
    {
        $rows = $this->getValue();
        if (!is_array($rows)) {
            throw new LocalizedException(__('Invalid status settings.'));
        }
        $clean = [];
        foreach (Config::STATUSES as $code) {
            $row = is_array($rows[$code] ?? null) ? $rows[$code] : [];
            // control characters (line breaks, tabs, NUL) dropped: the label goes into email subjects and badges
            $label = trim((string)preg_replace('/\p{Cc}+/u', '', is_string($row['label'] ?? null) ? $row['label'] : ''));
            $colour = strtolower(trim(is_string($row['colour'] ?? null) ? $row['colour'] : ''));
            if (mb_strlen($label) > self::MAX_LABEL) {
                throw new LocalizedException(__('A status label can have at most %1 characters.', self::MAX_LABEL));
            }
            if (!preg_match('/^#[0-9a-f]{6}$/', $colour)) {
                throw new LocalizedException(__('A status colour must look like #aabbcc.'));
            }
            $clean[$code] = ['label' => $label, 'colour' => $colour, 'notify' => ($row['notify'] ?? '0') === '1' ? 1 : 0];
        }
        $this->setValue((string)json_encode($clean));

        return parent::beforeSave();
    }
}
