<?php

namespace App\Service;

use App\Entity\Salle;

/**
 * Résultat de l'analyse d'une salle pour un créneau.
 */
final class DisponibiliteSalle
{
    /**
     * @param list<ConflitSeance> $conflits séances occupant la salle sur le créneau
     */
    public function __construct(
        public readonly Salle $salle,
        public readonly array $conflits,
        public readonly ?int $effectifGroupe = null,
    ) {
    }

    /** Salle marquée indisponible (hors service) dans sa fiche. */
    public function estHorsService(): bool
    {
        return $this->salle->isDisponible() === false;
    }

    public function estOccupee(): bool
    {
        return $this->conflits !== [];
    }

    public function estDisponible(): bool
    {
        return !$this->estHorsService() && !$this->estOccupee();
    }

    /** null si l'effectif du groupe est inconnu. */
    public function capaciteSuffisante(): ?bool
    {
        if ($this->effectifGroupe === null || $this->salle->getCapacite() === null) {
            return null;
        }

        return $this->salle->getCapacite() >= $this->effectifGroupe;
    }

    /** @return list<string> */
    public function raisons(): array
    {
        $raisons = [];

        if ($this->estHorsService()) {
            $raisons[] = 'Salle marquée indisponible (hors service).';
        }

        foreach ($this->conflits as $conflit) {
            $raisons[] = 'Occupée par ' . $conflit->description() . ' ' . $conflit->datesFormatees() . '.';
        }

        return $raisons;
    }
}
