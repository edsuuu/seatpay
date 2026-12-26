<?php

declare(strict_types=1);

namespace App\Domain;

final class OptionSelection
{
    /**
     * Confere a escolha contra os grupos do item e devolve o preço da unidade.
     *
     * @param  array<int, array{name: string, min: int, max: int, options: array<int, int>}>  $groups  opções como id => acréscimo em centavos
     * @param  array<int, int>  $chosenIds
     *
     * @throws BusinessRuleException
     */
    public static function unitPriceCents(int $basePriceCents, array $groups, array $chosenIds): int
    {
        if (count($chosenIds) !== count(array_unique($chosenIds))) {
            throw new BusinessRuleException('A mesma opção veio duas vezes.');
        }

        $priceCents = $basePriceCents;
        $remainingIds = $chosenIds;
        foreach ($groups as $group) {
            $chosenInGroup = array_intersect($chosenIds, array_keys($group['options']));
            if (count($chosenInGroup) < $group['min']) {
                throw new BusinessRuleException("Escolha {$group['name']}.");
            }
            if (count($chosenInGroup) > $group['max']) {
                throw new BusinessRuleException("Em {$group['name']}, escolha no máximo {$group['max']}.");
            }

            foreach ($chosenInGroup as $optionId) {
                $priceCents += $group['options'][$optionId];
            }
            $remainingIds = array_diff($remainingIds, $chosenInGroup);
        }

        if (count($remainingIds) > 0) {
            throw new BusinessRuleException('Esta opção não é deste item.');
        }

        return $priceCents;
    }
}
