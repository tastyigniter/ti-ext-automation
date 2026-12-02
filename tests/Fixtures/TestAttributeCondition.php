<?php

declare(strict_types=1);

namespace Igniter\Automation\Tests\Fixtures;

use Igniter\Automation\Classes\BaseModelAttributesCondition;
use Override;

class TestAttributeCondition extends BaseModelAttributesCondition
{
    #[Override]
    public function conditionDetails(): array
    {
        return [
            'name' => 'Test attribute',
            'description' => 'Test attribute description',
        ];
    }

    #[Override]
    public function eventGroups(): array
    {
        return ['order'];
    }

    #[Override]
    public function defineModelAttributes(): array
    {
        return [
            'order_type' => ['label' => 'Order type'],
            'total_items' => ['label' => 'Total items'],
            'location_id' => [
                'label' => 'Location',
                'input' => 'select',
                'values' => ['1' => 'Downtown', '2' => 'Uptown'],
                'multiple' => true,
                'operators' => ['in', 'not_in', 'is_empty'],
            ],
            'guest_count' => ['label' => 'Guests', 'type' => 'number', 'operators' => ['greater', 'less']],
            'notify_customer' => ['label' => 'Notify customer', 'type' => 'boolean', 'operators' => ['is']],
        ];
    }
}
