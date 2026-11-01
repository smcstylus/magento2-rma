<?php
/**
 * SMCstylus_Rma – Grid status column (label and colour per row's store view).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Ui\Component\Listing\Column;

use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;
use SMCstylus\Rma\Model\StatusPresenter;

class Status extends Column
{
    /** @var StatusPresenter */
    private StatusPresenter $presenter;

    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        StatusPresenter $presenter,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
        $this->presenter = $presenter;
    }

    /**
     * Adds status_label (plain text) and status_style (validated colours) next to the raw status code.
     *
     * @inheritdoc
     */
    public function prepareDataSource(array $dataSource)
    {
        foreach ($dataSource['data']['items'] ?? [] as $i => $item) {
            $status = (string)($item['status'] ?? '');
            $store = (int)($item['store_id'] ?? 0);
            $dataSource['data']['items'][$i]['status_label'] = $this->presenter->label($status, $store);
            $dataSource['data']['items'][$i]['status_style'] = $this->presenter->style($status, $store);
        }

        return $dataSource;
    }
}
