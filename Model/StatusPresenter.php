<?php
/**
 * SMCstylus_Rma – Status label and badge colour resolver.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model;

use SMCstylus\Rma\Model\Config\Source\Status;

/**
 * The one place that turns a status code into text and colour; every page and email goes through it.
 */
class StatusPresenter
{
    public const FALLBACK_COLOUR = '#e0e0e0';

    /** @var Config */
    private Config $config;

    /** @var Status */
    private Status $statuses;

    public function __construct(Config $config, Status $statuses)
    {
        $this->config = $config;
        $this->statuses = $statuses;
    }

    /**
     * The label set for the store, else the translated default (translated in the current locale).
     *
     * @param string $status
     * @param int $storeId
     * @return string plain text, escape on output
     */
    public function label(string $status, int $storeId): string
    {
        $own = trim((string)($this->config->getStatusRows($storeId)[$status]['label'] ?? ''));

        return $own !== '' ? $own : $this->defaultLabel($status);
    }

    /**
     * @param string $status
     * @return string the translated default label, the code itself for an unknown status
     */
    public function defaultLabel(string $status): string
    {
        foreach ($this->statuses->toOptionArray() as $o) {
            if ((string)$o['value'] === $status) {
                return (string)$o['label'];
            }
        }

        return $status;
    }

    /**
     * @param int $storeId
     * @return array<string,string> every status code => label
     */
    public function all(int $storeId): array
    {
        $out = [];
        foreach ($this->statuses->toOptionArray() as $o) {
            $out[(string)$o['value']] = $this->label((string)$o['value'], $storeId);
        }

        return $out;
    }

    /**
     * @param string $status
     * @param int $storeId
     * @return string a validated #rrggbb (lower case), never raw configuration
     */
    public function colour(string $status, int $storeId = 0): string
    {
        $c = strtolower(trim((string)($this->config->getStatusRows($storeId)[$status]['colour'] ?? '')));

        return preg_match('/^#[0-9a-f]{6}$/', $c) ? $c : self::FALLBACK_COLOUR;
    }

    /**
     * @param string $status
     * @param int $storeId
     * @return string "background:#rrggbb;color:#rrggbb" with a readable text colour; safe to put in a style attribute
     */
    public function style(string $status, int $storeId = 0): string
    {
        $c = $this->colour($status, $storeId);
        [$r, $g, $b] = array_map('hexdec', str_split(substr($c, 1), 2));
        $text = (0.299 * $r + 0.587 * $g + 0.114 * $b) > 150 ? '#222222' : '#ffffff';

        return 'background:' . $c . ';color:' . $text;
    }
}
