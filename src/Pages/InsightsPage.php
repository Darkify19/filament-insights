<?php

namespace CarlJanzell\FilamentInsights\Pages;

use CarlJanzell\FilamentInsights\Pages\Concerns\InteractsWithInsightsDashboard;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Str;

/**
 * A dashboard page under one resource. Subclass it per resource:
 *
 *     class AttendanceInsights extends InsightsPage
 *     {
 *         protected static string $resource = AttendanceResource::class;
 *     }
 *
 * and register it in the resource's getPages(): 'insights' => AttendanceInsights::route('/insights').
 */
abstract class InsightsPage extends Page
{
    use InteractsWithInsightsDashboard;

    protected static ?string $breadcrumb = 'Insights';

    public static function getDataSources(): array
    {
        $resource = static::getResource();

        return [
            $resource => Str::ucfirst($resource::getPluralModelLabel()),
        ];
    }

    public function getTitle(): string
    {
        return static::$title ?? Str::ucfirst(static::getResource()::getModelLabel()).' insights';
    }

    /**
     * A header action for the resource's list page that links here.
     */
    public static function linkAction(): Action
    {
        return Action::make('insights')
            ->label('Insights')
            ->icon('heroicon-o-chart-bar')
            ->color('gray')
            ->url(static::getUrl());
    }
}
