<?php

namespace Platform\ManagementBook\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\ManagementBook\Tools\Concerns\HandlesFocusAreaItems;

class ListMilestonesTool implements ToolContract, ToolMetadataContract
{
    use HandlesFocusAreaItems;

    public function getName(): string
    {
        return 'management-book.milestones.GET';
    }

    public function getDescription(): string
    {
        return 'GET /management-book/milestones - Listet Meilensteine (nur sichtbare Books), nach Fokusraum/Reihenfolge sortiert. Einzelnes Element: id=<id>. Filter: management_book_id, focus_area_id, target_year, target_quarter, status, search, limit/offset. Meilensteine sind Waypoints der Transformation Map: target_year + target_quarter (1-4), optional target_date; status (planned|in_progress|reached|missed|cancelled, Default planned). Gesamtbild über die Zeit: management-book.transformation_map.GET.';
    }

    public function getSchema(): array
    {
        return $this->itemListSchema('milestone');
    }

    public function execute(array $arguments, ToolContext $context): ToolResult
    {
        return $this->runItemList('milestone', $arguments, $context);
    }

    public function getMetadata(): array
    {
        $meta = $this->toolMetadata('milestones', 'GET');
        $item = ['type' => 'object', 'properties' => [
            'id' => ['type' => 'integer'],
            'uuid' => ['type' => 'string'],
            'team_id' => ['type' => 'integer'],
            'management_book_id' => ['type' => ['integer', 'null']],
            'focus_area_id' => ['type' => ['integer', 'null']],
            'title' => ['type' => ['string', 'null']],
            'description' => ['type' => ['string', 'null']],
            'central_question' => ['type' => ['string', 'null']],
            'order' => ['type' => 'integer'],
            'target_date' => ['type' => ['string', 'null'], 'description' => 'YYYY-MM-DD.'],
            'target_year' => ['type' => ['integer', 'null']],
            'target_quarter' => ['type' => ['integer', 'null'], 'description' => '1–4.'],
            'status' => ['type' => ['string', 'null'], 'description' => 'planned|in_progress|reached|missed|cancelled.'],
            'status_label' => ['type' => ['string', 'null']],
            'reached_at' => ['type' => ['string', 'null'], 'description' => 'YYYY-MM-DD.'],
            'created_by' => ['type' => ['integer', 'null']],
            'created_at' => ['type' => ['string', 'null'], 'description' => 'ISO8601.'],
            'updated_at' => ['type' => ['string', 'null'], 'description' => 'ISO8601.'],
        ]];
        $meta['output_schema'] = [
            'type' => 'object',
            'description' => 'Bei id nur {milestone}. Sonst Liste {milestones,total,team_id}.',
            'properties' => [
                'milestones' => ['type' => 'array', 'items' => $item],
                'milestone' => $item + ['description' => 'Nur bei Abfrage per id.'],
                'total' => ['type' => 'integer', 'description' => 'Gesamtzahl vor Paginierung.'],
                'team_id' => ['type' => 'integer'],
            ],
        ];

        return $meta;
    }
}
