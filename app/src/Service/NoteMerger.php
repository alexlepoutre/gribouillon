<?php

namespace App\Service;

/**
 * Fusion des modifications concurrentes sur une note.
 *
 * Chaque client garde une copie de l'état serveur qu'il a reçu en dernier
 * (« base »). Quand il envoie sa version, le serveur dispose donc des trois
 * termes nécessaires — base, version du client, version du serveur — et peut
 * fusionner sans écraser le travail de l'autre personne.
 */
class NoteMerger
{
    /** Nombre d'identifiants de traits supprimés conservés comme pierres tombales. */
    private const MAX_TOMBSTONES = 1000;

    /**
     * Fusion à trois termes sur du texte.
     *
     * Les deux zones modifiées sont repérées par leur préfixe et leur suffixe
     * communs avec la base. Si elles ne se chevauchent pas — deux personnes qui
     * écrivent à des endroits différents, le cas courant — les deux
     * modifications sont conservées. En cas de chevauchement franc, la
     * modification qui arrive l'emporte : elle est repartie vers l'autre client
     * au cycle suivant, les deux vues convergent.
     */
    public function mergeText(string $base, string $mine, string $theirs): string
    {
        if ($mine === $theirs) {
            return $mine;
        }
        if ($mine === $base) {
            return $theirs;
        }
        if ($theirs === $base) {
            return $mine;
        }

        [$mineStart, $mineEnd, $mineText] = $this->changedRegion($base, $mine);
        [$theirsStart, $theirsEnd, $theirsText] = $this->changedRegion($base, $theirs);

        if ($mineEnd <= $theirsStart) {
            return substr($base, 0, $mineStart)
                . $mineText
                . substr($base, $mineEnd, $theirsStart - $mineEnd)
                . $theirsText
                . substr($base, $theirsEnd);
        }

        if ($theirsEnd <= $mineStart) {
            return substr($base, 0, $theirsStart)
                . $theirsText
                . substr($base, $theirsEnd, $mineStart - $theirsEnd)
                . $mineText
                . substr($base, $mineEnd);
        }

        return $mine;
    }

    /**
     * Zone modifiée entre deux textes : [début, fin dans $base, texte de remplacement].
     *
     * Le découpage se fait en octets mais les morceaux sont toujours recollés sur
     * les mêmes frontières, ce qui laisse l'UTF-8 intact.
     */
    private function changedRegion(string $base, string $other): array
    {
        $baseLength = strlen($base);
        $otherLength = strlen($other);

        $start = 0;
        $maxStart = min($baseLength, $otherLength);
        while ($start < $maxStart && $base[$start] === $other[$start]) {
            $start++;
        }

        $baseEnd = $baseLength;
        $otherEnd = $otherLength;
        while ($baseEnd > $start && $otherEnd > $start && $base[$baseEnd - 1] === $other[$otherEnd - 1]) {
            $baseEnd--;
            $otherEnd--;
        }

        return [$start, $baseEnd, substr($other, $start, $otherEnd - $start)];
    }

    /**
     * Fusion des tableaux blancs : chaque trait porte un identifiant, la fusion
     * est donc l'union des traits des deux côtés, moins ceux que l'un ou l'autre
     * a effacés (gomme, lasso, « tout effacer »).
     *
     * @param array $server état enregistré
     * @param array $client état envoyé par le client (peut contenir `undeleted`,
     *                      les traits ressuscités par une annulation)
     */
    public function mergeCanvas(array $server, array $client): array
    {
        $deleted = array_flip(array_merge(
            $this->idList($server['deleted'] ?? []),
            $this->idList($client['deleted'] ?? [])
        ));
        foreach ($this->idList($client['undeleted'] ?? []) as $id) {
            unset($deleted[$id]);
        }

        $serverStrokes = $this->indexStrokes($server['strokes'] ?? []);
        $clientStrokes = $this->indexStrokes($client['strokes'] ?? []);

        // Ordre du serveur d'abord (stable pour tout le monde), puis les traits
        // que ce client vient de tracer et que le serveur ne connaît pas encore.
        $merged = [];
        foreach ($serverStrokes as $id => $stroke) {
            if (!isset($deleted[$id])) {
                $merged[$id] = $stroke;
            }
        }
        foreach ($clientStrokes as $id => $stroke) {
            if (!isset($deleted[$id]) && !isset($merged[$id])) {
                $merged[$id] = $stroke;
            }
        }

        // Les pierres tombales ne servent qu'à empêcher un trait effacé de
        // revenir par un client en retard : les plus anciennes sont oubliables.
        $tombstones = array_keys($deleted);
        if (count($tombstones) > self::MAX_TOMBSTONES) {
            $tombstones = array_slice($tombstones, -self::MAX_TOMBSTONES);
        }

        return [
            'strokes' => array_values($merged),
            'deleted' => $tombstones,
            'view' => $client['view'] ?? $server['view'] ?? null,
            // Échelle de référence (zoom du premier trait) : commune à tous,
            // la première enregistrée fait foi.
            'refZoom' => $this->zoomValue($server['refZoom'] ?? null) ?? $this->zoomValue($client['refZoom'] ?? null),
            'refWidth' => $this->zoomValue($server['refWidth'] ?? null) ?? $this->zoomValue($client['refWidth'] ?? null),
        ];
    }

    private function zoomValue(mixed $zoom): ?float
    {
        return is_numeric($zoom) && $zoom > 0 && $zoom < 1e6 ? (float) $zoom : null;
    }

    /**
     * @return array<string, array> traits indexés par identifiant, ordre préservé
     */
    private function indexStrokes(mixed $strokes): array
    {
        if (!is_array($strokes)) {
            return [];
        }

        $indexed = [];
        foreach ($strokes as $position => $stroke) {
            if (!is_array($stroke)) {
                continue;
            }
            // Les traits d'avant le partage n'ont pas d'identifiant : on leur en
            // donne un stable, dérivé de leur position, pour ne pas les dupliquer.
            $id = isset($stroke['id']) && is_string($stroke['id']) && $stroke['id'] !== ''
                ? $stroke['id']
                : 'legacy-' . $position;
            $stroke['id'] = $id;
            $indexed[$id] = $stroke;
        }

        return $indexed;
    }

    /**
     * @return string[]
     */
    private function idList(mixed $ids): array
    {
        if (!is_array($ids)) {
            return [];
        }

        return array_values(array_filter(
            array_map(static fn ($id) => is_string($id) ? $id : null, $ids)
        ));
    }
}
