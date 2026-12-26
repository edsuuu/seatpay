<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\BusinessRuleException;
use App\Domain\OptionSelection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property MenuCategory $category
 */
final class MenuItem extends Model
{
    protected $fillable = ['menu_category_id', 'station_id', 'name', 'description', 'price_cents', 'is_available', 'is_active'];

    /**
     * O preço de uma unidade com estas opções, sempre pelos valores do banco.
     *
     * @param  array<int, int>  $optionIds
     *
     * @throws BusinessRuleException
     */
    public function unitPriceCents(array $optionIds): int
    {
        if (! $this->is_active) {
            throw new BusinessRuleException("{$this->name} saiu do cardápio.");
        }
        if (! $this->is_available) {
            throw new BusinessRuleException("{$this->name} esgotou.");
        }

        $groups = [];
        foreach ($this->optionGroups as $group) {
            $groups[] = [
                'name' => $group->name,
                'min' => $group->min_select,
                'max' => $group->max_select,
                'options' => $group->options->mapWithKeys(fn (Option $option): array => [$option->id => $option->price_delta_cents])->all(),
            ];
        }

        return OptionSelection::unitPriceCents($this->price_cents, $groups, $optionIds);
    }

    /**
     * @param  array<int, int>  $optionIds
     * @return array<int, string>
     */
    public function optionNames(array $optionIds): array
    {
        $names = [];
        foreach ($this->optionGroups as $group) {
            foreach ($group->options->whereIn('id', $optionIds) as $option) {
                $names[] = $option->name;
            }
        }

        return $names;
    }

    public function stationId(): int
    {
        return $this->station_id ?? $this->category->station_id;
    }

    /**
     * @return BelongsTo<MenuCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class, 'menu_category_id');
    }

    /**
     * @return HasMany<OptionGroup, $this>
     */
    public function optionGroups(): HasMany
    {
        return $this->hasMany(OptionGroup::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'is_available' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
