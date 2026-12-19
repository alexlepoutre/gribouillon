<?php

namespace App\Controller;

use App\Entity\Checklist;
use App\Entity\ChecklistItem;

/**
 * Représentation JSON d'une checklist, partagée par la page de checklist et
 * l'instantané hors ligne des apps mobiles.
 */
trait ChecklistSerialization
{
    private static function compareItems(ChecklistItem $a, ChecklistItem $b): int
    {
        if ($a->isChecked() !== $b->isChecked()) {
            return $a->isChecked() <=> $b->isChecked();
        }
        if ($a->isChecked()) {
            return ($a->getCheckedAt() <=> $b->getCheckedAt()) ?: ($a->getId() <=> $b->getId());
        }
        return ($a->getPosition() <=> $b->getPosition()) ?: ($a->getId() <=> $b->getId());
    }

    /** @return ChecklistItem[] tâches actives de premier niveau, dans l'ordre affiché */
    private function sortedTopLevel(Checklist $checklist): array
    {
        $tops = array_values(array_filter(
            $checklist->getActiveItems()->toArray(),
            static fn (ChecklistItem $i) => $i->getEffectiveParent() === null
        ));
        usort($tops, [self::class, 'compareItems']);
        return $tops;
    }

    /** @return ChecklistItem[] sous-tâches actives d'une tâche, dans l'ordre affiché */
    private function childrenOf(Checklist $checklist, ChecklistItem $parent): array
    {
        $children = array_values(array_filter(
            $checklist->getActiveItems()->toArray(),
            static fn (ChecklistItem $i) => $i->getEffectiveParent() === $parent
        ));
        usort($children, [self::class, 'compareItems']);
        return $children;
    }

    private function serializeChecklist(Checklist $checklist): array
    {
        $tz = new \DateTimeZone('Europe/Paris');

        // Premier niveau : non cochés d'abord (ordre manuel), cochés à la fin ;
        // chaque tâche est suivie de ses sous-tâches, triées de la même façon.
        $items = [];
        foreach ($this->sortedTopLevel($checklist) as $top) {
            $items[] = $top;
            foreach ($this->childrenOf($checklist, $top) as $child) {
                $items[] = $child;
            }
        }

        $deleted = array_values(array_filter(
            $checklist->getItems()->toArray(),
            static fn (ChecklistItem $i) => $i->isDeleted()
        ));
        usort($deleted, static fn (ChecklistItem $a, ChecklistItem $b) =>
            ($b->getDeletedAt() <=> $a->getDeletedAt()) ?: ($b->getId() <=> $a->getId()));

        return [
            'title' => $checklist->getTitle(),
            'items' => array_map(static fn (ChecklistItem $item) => [
                'id' => $item->getId(),
                'parentId' => $item->getEffectiveParent()?->getId(),
                'label' => $item->getLabel(),
                'addedBy' => $item->getAddedBy(),
                'checked' => $item->isChecked(),
                'checkedBy' => $item->getCheckedBy(),
                'assignedTo' => $item->getAssignedTo(),
                'checkedAt' => $item->getCheckedAt()?->setTimezone($tz)->format('d/m/Y H:i'),
                'createdAt' => $item->getCreatedAt()?->setTimezone($tz)->format('d/m/Y H:i'),
            ], $items),
            'deletedItems' => array_map(static fn (ChecklistItem $item) => [
                'id' => $item->getId(),
                'label' => $item->getLabel(),
                'addedBy' => $item->getAddedBy(),
                'deletedAt' => $item->getDeletedAt()?->setTimezone($tz)->format('d/m/Y H:i'),
                'deletedBy' => $item->getDeletedBy(),
            ], $deleted),
        ];
    }
}
