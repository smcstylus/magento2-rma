<?php
/**
 * SMCstylus_Rma – Keyed hashes for stored visitor data (IP, order number), and the visitor's address.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model;

use Magento\Framework\App\DeploymentConfig;
use SMCstylus\MainCore\Model\Security\VisitorIp;

/**
 * sha256(value + crypt key): a sequential order number or an IP cannot be recovered from the table by guessing.
 */
class KeyedHash
{
    /** @var DeploymentConfig */
    private DeploymentConfig $deploymentConfig;

    /** @var VisitorIp */
    private VisitorIp $visitorIp;

    public function __construct(DeploymentConfig $deploymentConfig, VisitorIp $visitorIp)
    {
        $this->deploymentConfig = $deploymentConfig;
        $this->visitorIp = $visitorIp;
    }

    /**
     * @param string $value
     * @return string 64 hex
     */
    public function hash(string $value): string
    {
        return hash('sha256', $value . (string)$this->deploymentConfig->get('crypt/key'));
    }

    /**
     * @return string the current visitor's address (MainCore VisitorIp: Cloudflare-aware)
     */
    public function visitorIp(): string
    {
        return $this->visitorIp->get();
    }
}
