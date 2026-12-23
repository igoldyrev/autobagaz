<?php

namespace App\Services;

use App\Models\CatalogCategory;
use App\Models\Fitment;
use App\Models\Product;
use App\Models\VehicleConfiguration;
use App\Models\VehicleGeneration;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use Illuminate\Support\Collection;

class VehicleCatalogQuality
{
    public const LEVELS = ['make' => 'Марки', 'model' => 'Модели', 'generation' => 'Поколения', 'configuration' => 'Конфигурации'];

    public const PROBLEMS = [
        'no_models' => 'Нет активных моделей',
        'no_generations' => 'Нет активных поколений',
        'no_configurations' => 'Нет активных конфигураций',
        'no_fitments' => 'Нет привязок к группам',
        'inactive_fitments' => 'Все группы отключены',
        'no_racks' => 'Нет активных багажников с действующей связью',
    ];

    public const REASONS = self::PROBLEMS + [
        'empty' => 'Все активные варианты пусты',
        'partial' => 'Заполнено частично',
        'full' => 'Заполнено',
        'disabled' => 'Запись отключена',
        'parent' => 'Отключён родитель',
        'outside' => 'Марка вне раздела «Автобагажники»',
        'root' => 'Нет активного раздела «Автобагажники»',
    ];

    public const STATUSES = ['visible' => 'В каталоге', 'hidden' => 'Скрыто автоматически', 'excluded' => 'Вне проверки'];

    public function directory(string $level, ?string $status, ?string $reason): Collection
    {
        $items = $this->levels()[$level];

        return $items->when($status, fn ($rows) => $rows->where('status', $status))
            ->when($reason, fn ($rows) => $rows->where('reason', $reason));
    }

    public function levels(): array
    {
        $root = CatalogCategory::active()->whereNull('parent_id')->where('slug', 'autobagazhniki')->first();
        $linked = $root?->vehicleMakes()->pluck('vehicle_makes.id')->flip();
        $levels = [];
        $parentLevel = null;
        // Сначала исключаем недоступные ветки сверху вниз.
        foreach ([
            'make' => VehicleMake::class,
            'model' => VehicleModel::class,
            'generation' => VehicleGeneration::class,
            'configuration' => VehicleConfiguration::class,
        ] as $level => $class) {
            $name = $level === 'configuration' ? 'display_name' : 'name';
            $parentKey = $parentLevel ? "vehicle_{$parentLevel}_id" : null;
            $levels[$level] = $class::query()->select(['id', 'slug', 'is_active', "$name as label"])
                ->when($parentKey, fn ($query) => $query->addSelect("$parentKey as parent_id"))
                ->orderBy($name)->orderBy('id')->toBase()->get()->keyBy('id');
            foreach ($levels[$level] as $row) {
                $parent = $parentLevel ? $levels[$parentLevel][$row->parent_id] : null;
                $row->level = $level;
                $row->parentLevel = $parentLevel;
                $row->ids = [...($parent->ids ?? []), $level => $row->id];
                $row->slugs = [...($parent->slugs ?? []), $row->slug];
                $row->path = $parent ? $parent->path.' → '.$row->label : $row->label;
                $row->total = $row->count = 0;
                $row->blockedBy = $parent->blockedBy ?? null;
                $row->reason = match (true) {
                    ! $row->is_active => 'disabled',
                    $row->blockedBy !== null => 'parent',
                    ! $root => 'root',
                    ! $linked->has($row->ids['make']) => 'outside',
                    default => null,
                };
                if (! $row->is_active) {
                    $row->blockedBy ??= $level;
                }
            }
            $parentLevel = $level;
        }

        $groups = VehicleConfiguration::query()->has('fitments')->pluck('id')->flip();
        $active = VehicleConfiguration::query()->whereHas('fitments', fn ($query) => $query->active())->pluck('id')->flip();
        $racks = $this->rackCounts();
        // Сворачиваем дерево снизу вверх, считая только непосредственных детей.
        foreach (array_reverse(array_keys($levels)) as $level) {
            foreach ($levels[$level] as $row) {
                if ($row->reason !== null) {
                    $row->status = 'excluded';

                    continue;
                }
                if ($level === 'configuration') {
                    $row->count = (int) $racks->get($row->id, 0);
                    $row->reason = match (true) {
                        $row->count > 0 => 'full',
                        ! $groups->has($row->id) => 'no_fitments',
                        ! $active->has($row->id) => 'inactive_fitments',
                        default => 'no_racks',
                    };
                } else {
                    $row->reason = match (true) {
                        ! $row->total => match ($level) {
                            'make' => 'no_models',
                            'model' => 'no_generations',
                            'generation' => 'no_configurations',
                        },
                        ! $row->count => 'empty',
                        $row->count < $row->total => 'partial',
                        default => 'full',
                    };
                }
                $row->status = $row->count ? 'visible' : 'hidden';
                if ($level !== 'make') {
                    $parent = $levels[$row->parentLevel][$row->parent_id];
                    $parent->total++;
                    $parent->count += (int) ($row->count > 0);
                }
            }
        }

        return $levels;
    }

    private function rackCounts(): Collection
    {
        return Product::query()->join('fitment_product', 'products.id', '=', 'fitment_product.product_id')
            ->join('fitment_vehicle_configuration as fc', 'fc.fitment_id', '=', 'fitment_product.fitment_id')
            ->activeFitmentRoofRacks()->whereIn('fc.fitment_id', Fitment::active()->select('id'))
            ->groupBy('fc.vehicle_configuration_id')
            ->selectRaw('fc.vehicle_configuration_id, count(distinct products.id) as rack_count')
            ->toBase()->pluck('rack_count', 'vehicle_configuration_id');
    }
}
