<?php

namespace Platform\ManagementBook\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\ManagementBook\Tools\Concerns\HandlesMeetingChildren;

class ListDecisionsTool implements ToolContract, ToolMetadataContract
{
    use HandlesMeetingChildren;

    public function getName(): string
    {
        return 'management-book.decisions.GET';
    }

    public function getDescription(): string
    {
        return 'GET /management-book/decisions - Listet Beschlüsse von Sitzungen (nur sichtbare), nach Fälligkeit sortiert. Einzelner Beschluss: id. Filter: meeting_id, agenda_item_id, status (open/implemented/discarded), owner_user_id/owner_agent_id, due_before, search, limit/offset.';
    }

    public function getSchema(): array
    {
        return $this->childListSchema('decision');
    }

    public function execute(array $arguments, ToolContext $context): ToolResult
    {
        return $this->runChildList('decision', $arguments, $context);
    }

    public function getMetadata(): array
    {
        $meta = $this->toolMetadata('decisions', 'GET');
        $meta['tags'] = ['management-book', 'meetings', 'decisions', 'get'];
        $item = ['type' => 'object', 'properties' => [
            'id' => ['type' => 'integer'],
            'uuid' => ['type' => 'string'],
            'team_id' => ['type' => 'integer'],
            'meeting_id' => ['type' => 'integer'],
            'agenda_item_id' => ['type' => ['integer', 'null']],
            'text' => ['type' => ['string', 'null']],
            'kind' => ['type' => ['string', 'null'], 'description' => 'Art je Gremienformat (Standard, wenn leer).'],
            'kind_label' => ['type' => ['string', 'null']],
            'status' => ['type' => ['string', 'null'], 'description' => 'open|implemented|discarded.'],
            'status_label' => ['type' => ['string', 'null']],
            'owner_user_id' => ['type' => ['integer', 'null']],
            'owner_agent_id' => ['type' => ['integer', 'null']],
            'due_date' => ['type' => ['string', 'null'], 'description' => 'YYYY-MM-DD.'],
            'linked_task_id' => ['type' => ['integer', 'null']],
            'created_by' => ['type' => ['integer', 'null']],
            'created_at' => ['type' => ['string', 'null'], 'description' => 'ISO8601.'],
            'updated_at' => ['type' => ['string', 'null'], 'description' => 'ISO8601.'],
        ]];
        $meta['output_schema'] = [
            'type' => 'object',
            'description' => 'Bei id nur {decision}. Sonst Liste {decisions,total,team_id}.',
            'properties' => [
                'decisions' => ['type' => 'array', 'items' => $item],
                'decision' => $item + ['description' => 'Nur bei Abfrage per id.'],
                'total' => ['type' => 'integer', 'description' => 'Gesamtzahl vor Paginierung.'],
                'team_id' => ['type' => 'integer'],
            ],
        ];

        return $meta;
    }
}
