<?php

namespace App\Service;

use App\Entity\Salle;
use App\Entity\Seance;
use App\Repository\AnnulationSeanceRepository;
use App\Repository\EtudiantRepository;
use App\Repository\SalleRepository;
use App\Repository\SeanceRepository;

/**
 * Disponibilité des salles, professeurs et groupes pour des séances récurrentes.
 *
 * Règles :
 * - deux séances se chevauchent si elles ont le même jour de semaine,
 *   des périodes [dateDebut, dateFin] qui se recoupent et des horaires
 *   qui se recoupent (créneaux adjacents autorisés : 10:00 fin / 10:00 début) ;
 * - le conflit n'existe que s'il reste au moins une date commune où
 *   AUCUNE des deux occurrences n'est annulée (AnnulationSeance) ;
 * - réactiver une occurrence (supprimer l'annulation) restaure le conflit.
 *
 * Coût : une requête pour les séances candidates, une pour les annulations
 * de toutes ces séances, quel que soit le nombre de semaines ou de salles.
 */
class SalleDisponibiliteService
{
    public function __construct(
        private SeanceRepository $seanceRepository,
        private AnnulationSeanceRepository $annulationRepository,
        private SalleRepository $salleRepository,
        private EtudiantRepository $etudiantRepository,
    ) {
    }

    /**
     * Vérifie si une salle est libre à une date pendant un créneau donné.
     * (API historique, conservée.)
     */
    public function estDisponible(
        Salle $salle,
        \DateTimeImmutable $date,
        \DateTimeInterface $heureDebut,
        \DateTimeInterface $heureFin
    ): bool {
        $creneau = CreneauSeance::pourDate($date, $heureDebut, $heureFin, $salle);

        return $this->trouverConflits($creneau) === [];
    }

    /**
     * Conflits du créneau avec les séances existantes partageant
     * sa salle, son professeur ou son groupe.
     *
     * @return list<ConflitSeance>
     */
    public function trouverConflits(CreneauSeance $creneau): array
    {
        if ($creneau->salle === null && $creneau->professeur === null && $creneau->groupe === null) {
            return [];
        }

        $seances = $this->seanceRepository->findChevauchements(
            $creneau,
            $creneau->salle,
            $creneau->professeur,
            $creneau->groupe
        );

        return $this->calculerConflits($creneau, $seances);
    }

    /**
     * Analyse toutes les salles pour le créneau (indépendamment de la salle choisie).
     * Calcule aussi les conflits professeur/groupe dans la même passe.
     *
     * @return array{salles: list<DisponibiliteSalle>, conflits: list<ConflitSeance>}
     */
    public function analyser(CreneauSeance $creneau): array
    {
        // Toutes les séances du créneau, quelle que soit la ressource.
        $seances = $this->seanceRepository->findChevauchements($creneau);
        $tous = $this->calculerConflits($creneau, $seances, true);

        $effectif = $creneau->groupe !== null
            ? $this->etudiantRepository->count(['groupe' => $creneau->groupe])
            : null;

        $parSalle = [];
        foreach ($tous as $conflit) {
            $parSalle[$conflit->seance->getSalle()?->getId()][] = $conflit;
        }

        $salles = [];
        foreach ($this->salleRepository->findBy([], ['numero' => 'ASC']) as $salle) {
            $salles[] = new DisponibiliteSalle($salle, $parSalle[$salle->getId()] ?? [], $effectif);
        }

        // Conflits propres au créneau (sa salle, son professeur, son groupe).
        $conflits = array_values(array_filter(
            $tous,
            static fn (ConflitSeance $c): bool => $c->ressources !== []
        ));

        return ['salles' => $salles, 'conflits' => $conflits];
    }

    /**
     * Messages d'erreur précis, regroupés par champ du formulaire.
     *
     * @param list<ConflitSeance> $conflits
     *
     * @return array<string, list<string>> clé = salle|professeur|groupe
     */
    public function messagesErreur(array $conflits): array
    {
        $messages = [];

        foreach ($conflits as $conflit) {
            $s = $conflit->seance;
            $quand = $conflit->datesFormatees();

            if ($conflit->concerne(ConflitSeance::SALLE)) {
                $messages[ConflitSeance::SALLE][] = sprintf(
                    'La salle %s est déjà occupée %s par %s.',
                    $s->getSalle()?->getNumero(),
                    $quand,
                    $conflit->description()
                );
            }

            if ($conflit->concerne(ConflitSeance::PROFESSEUR)) {
                $messages[ConflitSeance::PROFESSEUR][] = sprintf(
                    'Le professeur %s %s a déjà cours %s : %s.',
                    $s->getProfesseur()?->getNom(),
                    $s->getProfesseur()?->getPrenom(),
                    $quand,
                    $conflit->description()
                );
            }

            if ($conflit->concerne(ConflitSeance::GROUPE)) {
                $messages[ConflitSeance::GROUPE][] = sprintf(
                    'Le groupe %s a déjà cours %s : %s.',
                    $s->getGroupe()?->getNom(),
                    $quand,
                    $conflit->description()
                );
            }
        }

        return $messages;
    }

    /**
     * @param iterable<Seance> $seances
     * @param bool $garderSansRessource conserver aussi les chevauchements
     *                                  sans ressource commune (analyse des salles)
     *
     * @return list<ConflitSeance>
     */
    private function calculerConflits(
        CreneauSeance $creneau,
        iterable $seances,
        bool $garderSansRessource = false
    ): array {
        $candidates = [];

        foreach ($seances as $seance) {
            if ($creneau->seanceId !== null && $seance->getId() === $creneau->seanceId) {
                continue;
            }

            if ($this->chevauchePeriodeEtHoraire($creneau, $seance)) {
                $candidates[] = $seance;
            }
        }

        if ($candidates === []) {
            return [];
        }

        // Une seule requête pour toutes les annulations utiles.
        $idsAnnulations = array_map(static fn (Seance $s): ?int => $s->getId(), $candidates);
        if ($creneau->seanceId !== null) {
            $idsAnnulations[] = $creneau->seanceId;
        }

        $annulees = $this->annulationRepository->findDatesAnnuleesParSeance(
            $idsAnnulations,
            $creneau->dateDebut,
            $creneau->dateFin
        );

        $annuleesCreneau = $creneau->seanceId !== null
            ? ($annulees[$creneau->seanceId] ?? [])
            : [];

        $conflits = [];

        foreach ($candidates as $seance) {
            $ressources = $this->ressourcesCommunes($creneau, $seance);

            if ($ressources === [] && !$garderSansRessource) {
                continue;
            }

            $dates = $this->occurrencesActivesCommunes(
                $creneau,
                $seance,
                $annulees[$seance->getId()] ?? [],
                $annuleesCreneau
            );

            if ($dates !== []) {
                $conflits[] = new ConflitSeance($seance, $ressources, $dates);
            }
        }

        return $conflits;
    }

    private function chevauchePeriodeEtHoraire(CreneauSeance $creneau, Seance $seance): bool
    {
        if (
            $seance->getJourSemaine() !== $creneau->jourSemaine
            || $seance->getDateDebut() === null || $seance->getDateFin() === null
            || $seance->getHeureDebut() === null || $seance->getHeureFin() === null
        ) {
            return false;
        }

        return $seance->getDateDebut()->format('Y-m-d') <= $creneau->dateFin->format('Y-m-d')
            && $seance->getDateFin()->format('Y-m-d') >= $creneau->dateDebut->format('Y-m-d')
            && $seance->getHeureDebut()->format('H:i:s') < $creneau->fin()
            && $seance->getHeureFin()->format('H:i:s') > $creneau->debut();
    }

    /** @return list<string> */
    private function ressourcesCommunes(CreneauSeance $creneau, Seance $seance): array
    {
        $ressources = [];

        if ($this->meme($creneau->salle, $seance->getSalle())) {
            $ressources[] = ConflitSeance::SALLE;
        }
        if ($this->meme($creneau->professeur, $seance->getProfesseur())) {
            $ressources[] = ConflitSeance::PROFESSEUR;
        }
        if ($this->meme($creneau->groupe, $seance->getGroupe())) {
            $ressources[] = ConflitSeance::GROUPE;
        }

        return $ressources;
    }

    private function meme(?object $a, ?object $b): bool
    {
        if ($a === null || $b === null) {
            return false;
        }

        return $a === $b || ($a->getId() !== null && $a->getId() === $b->getId());
    }

    /**
     * Dates (Y-m-d) de la période commune où les deux occurrences sont actives.
     *
     * @param array<string, true> $annuleesSeance
     * @param array<string, true> $annuleesCreneau
     *
     * @return list<string>
     */
    private function occurrencesActivesCommunes(
        CreneauSeance $creneau,
        Seance $seance,
        array $annuleesSeance,
        array $annuleesCreneau
    ): array {
        $debut = max($creneau->dateDebut->format('Y-m-d'), $seance->getDateDebut()->format('Y-m-d'));
        $fin = min($creneau->dateFin->format('Y-m-d'), $seance->getDateFin()->format('Y-m-d'));

        $numeroJour = array_search($creneau->jourSemaine, CreneauSeance::JOURS, true);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $debut);
        $decalage = ($numeroJour - (int) $date->format('N') + 7) % 7;
        $date = $date->modify("+{$decalage} days");

        $dates = [];

        while (($jour = $date->format('Y-m-d')) <= $fin) {
            if (!isset($annuleesSeance[$jour]) && !isset($annuleesCreneau[$jour])) {
                $dates[] = $jour;
            }

            $date = $date->modify('+7 days');
        }

        return $dates;
    }
}
