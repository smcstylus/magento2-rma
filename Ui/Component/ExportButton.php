<?php
/**
 * SMCstylus_Rma – Export button that keeps the active quick filter.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Ui\Component;

use Magento\Ui\Component\ExportButton as CoreExportButton;

class ExportButton extends CoreExportButton
{
    /**
     * The export links carry the page's quick filter, so the file holds what the grid shows.
     *
     * @inheritdoc
     */
    protected function getAdditionalParams($config, $context)
    {
        $params = parent::getAdditionalParams($config, $context);
        $quick = $context->getRequestParam('quick');
        if (is_string($quick) && $quick !== '') {
            $params['quick'] = $quick;
        }

        return $params;
    }
}
