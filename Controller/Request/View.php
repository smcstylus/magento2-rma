<?php
/**
 * SMCstylus_Rma – One request: by the email view link (token), or by number for its owner / the guest-verified order.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Controller\Request;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use SMCstylus\Rma\Controller\AbstractAction;

/**
 * The token opens this one request and logs nobody in: it is exchanged for a session grant and the page redirects
 * to the token-less address, which renders from the session (and is what Cancel uses).
 */
class View extends AbstractAction implements HttpGetActionInterface
{
    protected function run(): ResultInterface
    {
        $token = $this->param('token');
        if ($token !== '') {
            $request = $this->access->grantByToken($token);
            return $request ? $this->redirect('smcrma/request/view', ['id' => $request->getIncrement()]) : $this->notFound();
        }
        $request = $this->access->request($this->param('id'));
        if (!$request) {
            return $this->notFound();
        }
        $page = $this->page((string)__('Request %1', $request->getIncrement()), ['rma' => $request]);
        $page->setHeader('Referrer-Policy', 'no-referrer', true);

        return $page;
    }
}
