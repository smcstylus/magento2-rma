<?php
/**
 * SMCstylus_Rma – Backend model for the code and label lists.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model\Config\Backend;

use Magento\Config\Model\Config\Backend\Serialized\ArraySerialized;
use Magento\Framework\Exception\LocalizedException;

class CodeLabel extends ArraySerialized
{
    /** @var int counts the lists built in this request: their row ids must not repeat across lists */
    private static int $lists = 0;

    /** @var int|null */
    private ?int $list = null;

    /**
     * @inheritdoc
     */
    protected function _afterLoad()
    {
        parent::_afterLoad();
        $rows = $this->getValue();
        if (is_array($rows)) {
            // Magento's field-array JavaScript requires CSS-safe row IDs, unique on the page: it finds a row by
            // its id, so equal ids in two lists wrote one list's values into the other.
            $this->setValue($this->rekey($rows));
        }
    }

    /**
     * @inheritdoc
     */
    public function beforeSave()
    {
        $rows = $this->getValue();
        if ($rows === null || $rows === '') {
            $rows = [];
        }
        if (!is_array($rows)) {
            throw new LocalizedException(__('Each row needs a code and a label.'));
        }
        unset($rows['__empty']);
        $seen = [];
        $clean = [];
        foreach ($rows as $row) {
            $code = is_array($row) && is_string($row['code'] ?? null) ? trim($row['code']) : '';
            $label = is_array($row) && is_string($row['label'] ?? null) ? trim($row['label']) : '';
            if (!preg_match('/^[a-z0-9_]{1,64}$/', $code) || $label === '') {
                throw new LocalizedException(__('Each row needs a code (a-z, 0-9, underscore) and a label.'));
            }
            if (isset($seen[$code])) {
                throw new LocalizedException(__('A code can appear only once in a list.'));
            }
            $seen[$code] = true;
            $clean[] = ['code' => $code, 'label' => $label];
        }
        $this->setValue($this->rekey($clean));

        return parent::beforeSave();
    }

    /**
     * @param array $rows
     * @return array
     */
    private function rekey(array $rows): array
    {
        $this->list ??= ++self::$lists;
        $out = [];
        foreach (array_values($rows) as $i => $row) {
            $out['row_' . $this->list . '_' . $i] = $row;
        }

        return $out;
    }
}
