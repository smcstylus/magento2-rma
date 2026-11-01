<?php
/**
 * SMCstylus_Rma – Keeps the strict policy of attachment downloads.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Plugin;

use Magento\Csp\Api\CspRendererInterface;
use Magento\Framework\App\Response\HttpInterface;
use SMCstylus\Rma\Model\Messages;

/**
 * The site policy is written with replace=true and would overwrite the download's "default-src 'none'":
 * a response that already carries exactly that policy is left alone.
 */
class SkipSiteCsp
{
    /**
     * @param CspRendererInterface $subject
     * @param callable $proceed
     * @param HttpInterface $response
     * @return void
     */
    public function aroundRender(CspRendererInterface $subject, callable $proceed, HttpInterface $response): void
    {
        $header = $response->getHeader('Content-Security-Policy');
        // the header class normalizes the value to "default-src 'none';"
        if ($header && rtrim($header->getFieldValue(), '; ') === Messages::DOWNLOAD_CSP) {
            return;
        }
        $proceed($response);
    }
}
