<?php

namespace CarlJanzell\FilamentInsights\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One dashboard per insights page, keyed by the page class.
 *
 * `widgets` stores either a legacy flat list of widget configs or a v2 tabbed
 * envelope `{ version: 2, tabs: [{ id, label, icon, description, widgets }] }`.
 *
 * @property string $key
 * @property array<int|string, mixed>|null $widgets
 */
class InsightDashboard extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'widgets' => 'array',
        ];
    }
}
