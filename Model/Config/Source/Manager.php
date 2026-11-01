<?php
/**
 * SMCstylus_Rma – Admin users as request managers (grid filter and column).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\User\Model\ResourceModel\User\CollectionFactory;

class Manager implements OptionSourceInterface
{
    /** @var CollectionFactory */
    private CollectionFactory $users;

    public function __construct(CollectionFactory $users)
    {
        $this->users = $users;
    }

    /**
     * Every admin user, inactive ones too: a request keeps its manager after the account is switched off.
     *
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        $out = [];
        foreach ($this->users->create()->setOrder('firstname', 'ASC') as $user) {
            $out[] = ['value' => (int)$user->getId(),
                'label' => trim($user->getFirstname() . ' ' . $user->getLastname()) ?: (string)$user->getUsername()];
        }

        return $out;
    }
}
