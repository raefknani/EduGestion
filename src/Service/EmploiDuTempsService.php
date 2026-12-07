<?php

namespace App\Service;

use App\Entity\AnnulationSeance;
use App\Entity\Groupe;
use App\Entity\Professeur;
use App\Entity\Salle;
use App\Entity\Seance;
use App\Repository\AnnulationSeanceRepository;
use App\Repository\SeanceRepository;

/**
 * Construit l'emploi du temps d'une semaine (lundi → samedi) pour un groupe,
 * un professeur, une salle, ou tout l'établissement.
 *
 * Règles (identiques à l'existant) : une séance récurrente apparaît un jour J
 * si J est son jour de semaine et si dateDebut <= J <= dateFin ; l'occurrence
 * est « annulée » si une AnnulationSeance existe pour (séance, J).
 *
 * Deux requêtes au total : séances de la période, puis leurs annulations.
 */
class EmploiDuTempsService
{
    /** Jours affichés (le dimanche n'est pas proposé dans le formulaire des séances). */
    public const JOURS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];

    /** Plage horaire minimale affichée, élargie si une séance en sort. */
    private const HEURE_MIN = 8 * 60;
    private const HEURE_MAX = 18 * 60;

    /** Nombre de couleurs de la palette (classes CSS edt-couleur-0 … 7). */
    private const COULEURS = 8;

    public function __construct(
        private SeanceRepository $seanceRepository,
        private AnnulationSeanceRepository $annulationRepository,
    ) {
    }

    /**
     * Lundi de la semaine contenant la date « Y-m-d » demandée
     * (aujourd'hui si absente ou invalide).
     */
    public function lundi(?string $dateDemandee, ?\DateTimeImmutable $aujourdhui = null): \DateTimeImmutable
    {
        $date = null;

        if (\is_string($dateDemandee) && $dateDemandee !== '') {
            $candidate = \DateTimeImmutable::createFromFormat('!Y-m-d', $dateDemandee);

            if ($candidate !== false && $candidate->format('Y-m-d') === $dateDemandee) {
                $date = $candidate;
            }
        }

        $date ??= $aujourdhui ?? new \DateTimeImmutable('today');

        return $date->setTime(0, 0)->modify('-' . ((int) $date->format('N') - 1) . ' days');
    }

    /**
     * @return array{
     *     debut: \DateTimeImmutable,
     *     fin: \DateTimeImmutable,
     *     precedente: string,
     *     suivante: string,
     *     estSemaineCourante: bool,
     *     jours: list<array{nom: string, date: \DateTimeImmutable, estAujourdhui: bool, occurrences: list<array>}>,
     *     heures: list<int>,
     *     heureMin: int,
     *     heureMax: int,
     *     total: int,
     *     annulees: int
     * }
     */
    public function semaine(
        \DateTimeImmutable $lundi,
        ?Groupe $groupe = null,
        ?Professeur $professeur = null,
        ?Salle $salle = null,
        ?\DateTimeImmutable $aujourdhui = null
    ): array {
        $samedi = $lundi->modify('+5 days');
        $aujourdhui = ($aujourdhui ?? new \DateTimeImmutable('today'))->format('Y-m-d');

        $seances = $this->seanceRepository->findPourPeriode($lundi, $samedi, $groupe, $professeur, $salle);

        $annulations = [];
        foreach (
            $this->annulationRepository->findParSeancesEtPeriode(
                array_map(static fn (Seance $s): ?int => $s->getId(), $seances),
                $lundi,
                $samedi
            ) as $annulation
        ) {
            $annulations[$this->cle($annulation->getSeance(), $annulation->getDateAnnulation())] = $annulation;
        }

        $jours = [];
        $min = self::HEURE_MIN;
        $max = self::HEURE_MAX;
        $total = 0;
        $annulees = 0;

        foreach (self::JOURS as $index => $nom) {
            $date = $lundi->modify("+{$index} days");
            $ymd = $date->format('Y-m-d');
            $occurrences = [];

            foreach ($seances as $seance) {
                if (!$this->aLieuLe($seance, $nom, $ymd)) {
                    continue;
                }

                $debut = $this->minutes($seance->getHeureDebut());
                $fin = $this->minutes($seance->getHeureFin());
                $annulation = $annulations[$this->cle($seance, $date)] ?? null;

                $occurrences[] = [
                    'seance' => $seance,
                    'date' => $date,
                    'annulation' => $annulation,
                    'estAnnulee' => $annulation !== null,
                    'debut' => $debut,
                    'fin' => $fin,
                    'couleur' => ($seance->getMatiere()?->getId() ?? 0) % self::COULEURS,
                ];

                $min = min($min, intdiv($debut, 60) * 60);
                $max = max($max, (int) ceil($fin / 60) * 60);
                ++$total;
                $annulees += $annulation !== null ? 1 : 0;
            }

            usort($occurrences, static fn (array $a, array $b): int => [$a['debut'], $a['fin']] <=> [$b['debut'], $b['fin']]);

            $jours[] = [
                'nom' => $nom,
                'date' => $date,
                'estAujourdhui' => $ymd === $aujourdhui,
                'occurrences' => $this->placerEnColonnes($occurrences),
            ];
        }

        // Position verticale (en %) dans la plage horaire finale.
        $duree = $max - $min;
        foreach ($jours as &$jour) {
            foreach ($jour['occurrences'] as &$occurrence) {
                $occurrence['haut'] = round(($occurrence['debut'] - $min) / $duree * 100, 4);
                $occurrence['hauteur'] = round(($occurrence['fin'] - $occurrence['debut']) / $duree * 100, 4);
            }
            unset($occurrence);
        }
        unset($jour);

        return [
            'debut' => $lundi,
            'fin' => $samedi,
            'precedente' => $lundi->modify('-7 days')->format('Y-m-d'),
            'suivante' => $lundi->modify('+7 days')->format('Y-m-d'),
            'estSemaineCourante' => $lundi->format('Y-m-d') <= $aujourdhui && $aujourdhui <= $lundi->modify('+6 days')->format('Y-m-d'),
            'jours' => $jours,
            'heures' => range($min / 60, $max / 60 - 1),
            'heureMin' => $min,
            'heureMax' => $max,
            'total' => $total,
            'annulees' => $annulees,
        ];
    }

    /**
     * Occurrences à venir pour un étudiant (groupe) ou un professeur.
     *
     * @return list<array{seance: Seance, date: \DateTimeImmutable}>
     */
    public function prochainesSeances(
        \DateTimeImmutable $maintenant,
        ?Groupe $groupe = null,
        ?Professeur $professeur = null,
        int $limite = 5,
        int $horizonJours = 60
    ): array {
        if ($limite < 1 || $horizonJours < 1) {
            throw new \InvalidArgumentException('La limite et l’horizon doivent être positifs.');
        }

        $aujourdhui = $maintenant->setTime(0, 0);
        $finPeriode = $aujourdhui->modify("+{$horizonJours} days");
        $seances = $this->seanceRepository->findPourPeriode($aujourdhui, $finPeriode, $groupe, $professeur);
        $annulations = $this->annulationRepository->findDatesAnnuleesParSeance(
            array_map(static fn (Seance $seance): ?int => $seance->getId(), $seances),
            $aujourdhui,
            $finPeriode
        );
        $resultat = [];

        for ($date = $aujourdhui; $date <= $finPeriode; $date = $date->modify('+1 day')) {
            $numeroJour = (int) $date->format('N');
            if ($numeroJour > \count(self::JOURS)) {
                continue;
            }

            $jour = self::JOURS[$numeroJour - 1];
            foreach ($seances as $seance) {
                if (!$this->aLieuLe($seance, $jour, $date->format('Y-m-d'))) {
                    continue;
                }

                $id = $seance->getId();
                if ($id === null || isset($annulations[$id][$date->format('Y-m-d')])) {
                    continue;
                }

                $heureDebut = $seance->getHeureDebut();
                if ($heureDebut === null) {
                    continue;
                }

                $debut = $date->setTime(
                    (int) $heureDebut->format('H'),
                    (int) $heureDebut->format('i'),
                    (int) $heureDebut->format('s')
                );
                if ($debut <= $maintenant) {
                    continue;
                }

                $resultat[] = ['seance' => $seance, 'date' => $date];
                if (\count($resultat) >= $limite) {
                    break 2;
                }
            }
        }

        return $resultat;
    }

    /** La séance récurrente a-t-elle une occurrence ce jour-là ? */
    private function aLieuLe(Seance $seance, string $jour, string $ymd): bool
    {
        return $seance->getJourSemaine() === $jour
            && $seance->getDateDebut() !== null
            && $seance->getDateFin() !== null
            && $seance->getHeureDebut() !== null
            && $seance->getHeureFin() !== null
            && $seance->getDateDebut()->format('Y-m-d') <= $ymd
            && $seance->getDateFin()->format('Y-m-d') >= $ymd;
    }

    /**
     * Répartit les séances qui se chevauchent en colonnes côte à côte.
     * Chaque occurrence reçoit « colonne » (0…n-1) et « colonnes » (n)
     * pour son groupe de chevauchement.
     *
     * @param list<array> $occurrences triées par heure de début
     *
     * @return list<array>
     */
    private function placerEnColonnes(array $occurrences): array
    {
        $groupe = [];      // indices du groupe de chevauchement courant
        $finsColonnes = []; // heure de fin de la dernière séance de chaque colonne
        $finGroupe = -1;

        $fermer = static function () use (&$occurrences, &$groupe, &$finsColonnes): void {
            foreach ($groupe as $i) {
                $occurrences[$i]['colonnes'] = \count($finsColonnes);
            }
            $groupe = [];
            $finsColonnes = [];
        };

        foreach ($occurrences as $i => $occurrence) {
            if ($occurrence['debut'] >= $finGroupe) {
                $fermer();
            }

            $colonne = null;
            foreach ($finsColonnes as $c => $finColonne) {
                if ($finColonne <= $occurrence['debut']) {
                    $colonne = $c;
                    break;
                }
            }
            $colonne ??= \count($finsColonnes);

            $finsColonnes[$colonne] = $occurrence['fin'];
            $occurrences[$i]['colonne'] = $colonne;
            $groupe[] = $i;
            $finGroupe = max($finGroupe, $occurrence['fin']);
        }

        $fermer();

        return $occurrences;
    }

    private function minutes(\DateTimeInterface $heure): int
    {
        return (int) $heure->format('G') * 60 + (int) $heure->format('i');
    }

    private function cle(?Seance $seance, ?\DateTimeInterface $date): string
    {
        return ($seance?->getId() ?? 0) . '_' . $date?->format('Y-m-d');
    }
}
