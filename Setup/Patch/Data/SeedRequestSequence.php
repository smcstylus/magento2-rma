<?php
/**
 * SMCstylus_Rma – Starts the request number sequence after the highest existing number.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Setup\Patch\Data;

use Magento\Framework\Setup\Patch\DataPatchInterface;
use SMCstylus\Rma\Model\Increment;

class SeedRequestSequence implements DataPatchInterface
{
    /** @var Increment */
    private Increment $increment;

    public function __construct(Increment $increment)
    {
        $this->increment = $increment;
    }

    /**
     * @inheritdoc
     */
    public function apply()
    {
        $this->increment->seed();

        return $this;
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public function getAliases(): array
    {
        return [];
    }
}
