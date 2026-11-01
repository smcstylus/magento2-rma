<?php
/**
 * SMCstylus_Rma – Requests grid data provider with the quick filter.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Ui\DataProvider;

use Magento\Framework\View\Element\UiComponent\DataProvider\DataProvider;

/**
 * The "quick" request parameter (open|all|pending|archived, default open = not archived) narrows the grid on the
 * server. It rides on the grid's update URL and on the export links, so reloads, bookmarks and the CSV agree.
 */
class Requests extends DataProvider
{
    public const ARCHIVED = ['resolved', 'rejected', 'canceled'];
    public const QUICK = ['open', 'all', 'pending', 'archived'];

    /**
     * @return string one of QUICK
     */
    public function quick(): string
    {
        $q = (string)$this->request->getParam('quick', 'open');

        return in_array($q, self::QUICK, true) ? $q : 'open';
    }

    /**
     * @inheritdoc
     */
    public function getSearchCriteria()
    {
        if (!$this->searchCriteria) {
            $map = [
                'open' => ['nin', self::ARCHIVED],
                'pending' => ['eq', 'pending'],
                'archived' => ['in', self::ARCHIVED],
            ];
            if (isset($map[$this->quick()])) {
                [$cond, $value] = $map[$this->quick()];
                $this->addFilter($this->filterBuilder->setField('status')->setConditionType($cond)->setValue($value)->create());
            }
        }

        return parent::getSearchCriteria();
    }

    /**
     * @inheritdoc
     */
    public function getConfigData()
    {
        $config = parent::getConfigData();
        if (isset($config['update_url']) && $this->quick() !== 'open') {
            $config['update_url'] = rtrim((string)$config['update_url'], '/') . '/quick/' . $this->quick() . '/';
        }

        return $config;
    }
}
