<?php
/**
 * SMCstylus_Rma – Return period text shown on product pages and in the cart.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model;

/**
 * Same text for every visitor of a store: depends only on the store's settings and the product flag. The return
 * rules (per customer group) are not applied here: a cacheable block has no customer group, so the general
 * return period is shown; the order page and the server use the rule.
 */
class ReturnInfo
{
    /** @var Config */
    private Config $config;

    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    /**
     * @param bool $noWithdrawal product is made to order (smc_rma_no_withdrawal = 1)
     * @param int $storeId
     * @return string
     */
    public function text(bool $noWithdrawal, int $storeId): string
    {
        $w = $this->config->getWithdrawalDays($storeId);
        $r = $this->config->getReturnDays($storeId);
        if ($noWithdrawal) {
            return (string)($r > 0
                ? __('Made to order — no right of withdrawal · Return within %1 days', $r)
                : __('Made to order — no right of withdrawal · Return without time limit'));
        }

        return (string)($r > 0
            ? __('Withdrawal within %1 days of delivery · Return within %2 days', $w, $r)
            : __('Withdrawal within %1 days of delivery · Return without time limit', $w));
    }
}
