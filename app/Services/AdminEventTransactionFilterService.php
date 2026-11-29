<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;

class AdminEventTransactionFilterService
{
    /**
     * Apply the Admin Event Transactions search and advanced filters.
     */
    public function apply(Builder $query, array $filters): void
    {
        // Apply global search across transaction ID, mobile and text fields.
        if (!empty($filters['search'])) {
            $search = trim($filters['search']);

            $query->where(function (Builder $builder) use ($search) {
                if (ctype_digit($search) && strlen($search) < 10) {
                    $builder->where('id', (int) $search);
                } elseif (ctype_digit($search) && strlen($search) === 10) {
                    $builder->where(
                        'beneficiary_phone_number',
                        'like',
                        "%{$search}%"
                    );
                } else {
                    $builder->where('beneficiary_name', 'like', "%{$search}%")
                        ->orWhere(
                            'beneficiary_phone_number',
                            'like',
                            "%{$search}%"
                        )
                        ->orWhere('event_type_name', 'like', "%{$search}%")
                        ->orWhere(
                            'event_category_name',
                            'like',
                            "%{$search}%"
                        );
                }
            });
        }

        if (!empty($filters['beneficiary_name'])) {
            $query->where(
                'beneficiary_name',
                'like',
                '%' . trim($filters['beneficiary_name']) . '%'
            );
        }

        if (!empty($filters['mobile'])) {
            $query->where(
                'beneficiary_phone_number',
                'like',
                '%' . trim($filters['mobile']) . '%'
            );
        }

        if (!empty($filters['event_type_id'])) {
            $query->where(
                'event_master_type_id',
                $filters['event_type_id']
            );
        }

        if (!empty($filters['event_category'])) {
            $query->where(
                'event_category_name',
                $filters['event_category']
            );
        }

        foreach ([
            'partner_id' => 'partner_id',
            'partner_center_id' => 'partner_center_id',
            'placement_partner_id' => 'partner_placement_user_id',
            'field_agent_id' => 'field_agent_id',
        ] as $filter => $column) {
            if (!empty($filters[$filter])) {
                $query->where($column, $filters[$filter]);
            }
        }

        if (!empty($filters['workflow_status'])) {
            $query->where('workflow_status', $filters['workflow_status']);
        }

        if (!empty($filters['review_status'])) {
            $query->where('review_status', $filters['review_status']);
        }

        if (!empty($filters['date_from'])) {
            $query->whereDate(
                'event_create_date',
                '>=',
                $filters['date_from']
            );
        }

        if (!empty($filters['date_to'])) {
            $query->whereDate(
                'event_create_date',
                '<=',
                $filters['date_to']
            );
        }
    }
}
