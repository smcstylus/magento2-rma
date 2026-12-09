<?php
/**
 * SMCstylus_Rma – Export button that keeps the active quick filter.
 *
 * @author    Mihai-Călin SIMION <smcstylus@gmail.com> | https://www.smcstylus.com
 * @copyright Copyright (c) 2026 Mihai-Călin SIMION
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
