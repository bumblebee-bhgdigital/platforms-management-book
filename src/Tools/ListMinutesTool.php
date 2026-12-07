<?php

namespace Platform\ManagementBook\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\ManagementBook\Tools\Concerns\HandlesMeetingChildren;

class ListMinutesTool implements ToolContract, ToolMetadataContract
{
    use HandlesMeetingChildren;

    public function getName(): string
    {
        return 'management-book.minutes.GET';
    }

    public function getDescription(): string
    {
        return 'GET /management-book/minutes - Listet Protokolle von Sitzungen (nur sichtbare). Einzelnes Protokoll: id. Filter: meeting_id, approved (true/false), search, limit/offset.';
    }

    public function getSchema(): array
    {
        return $this->childListSchema('minutes');
    }

    public function execute(array $arguments, ToolContext $context): ToolResult
    {
        return $this->runChildList('minutes', $arguments, $context);
    }

    public function getMetadata(): array
    {
        $meta = $this->toolMetadata('minutes', 'GET');
        $meta['tags'] = ['management-book', 'meetings', 'minutes', 'get'];
        $item = ['type' => 'object', 'properties' => [
            'id' => ['type' => 'integer'],
            'uuid' => ['type' => 'string'],
            'team_id' => ['type' => 'integer'],
            'meeting_id' => ['type' => 'integer'],
            'content' => ['type' => ['string', 'null'], 'description' => 'Protokolltext (Markdown).'],
            'approved_at' => ['type' => ['string', 'null'], 'description' => 'ISO8601; null = nicht freigegeben.'],
            'approved_by' => ['type' => ['integer', 'null']],
            'created_by' => ['type' => ['integer', 'null']],
            'created_at' => ['type' => ['string', 'null'], 'description' => 'ISO8601.'],
            'updated_at' => ['type' => ['string', 'null'], 'description' => 'ISO8601.'],
        ]];
        $meta['output_schema'] = [
            'type' => 'object',
            'description' => 'Bei id nur {minutes}. Sonst Liste {minutes,total,team_id}.',
            'properties' => [
                'minutes' => ['type' => 'array', 'items' => $item, 'description' => 'In der Liste die Protokoll-Zeilen; bei id das einzelne Protokoll-Objekt.'],
                'total' => ['type' => 'integer', 'description' => 'Gesamtzahl vor Paginierung.'],
                'team_id' => ['type' => 'integer'],
            ],
        ];

        return $meta;
    }
}
