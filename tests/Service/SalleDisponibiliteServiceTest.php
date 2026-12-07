<?php

namespace App\Tests\Service;

use App\Entity\Groupe;
use App\Entity\Matiere;
use App\Entity\Professeur;
use App\Entity\Salle;
use App\Entity\Seance;
use App\Repository\AnnulationSeanceRepository;
use App\Repository\EtudiantRepository;
use App\Repository\SalleRepository;
use App\Repository\SeanceRepository;
use App\Service\ConflitSeance;
use App\Service\CreneauSeance;
use App\Service\SalleDisponibiliteService;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires (sans base) de la logique de disponibilité :
 * chevauchements, récurrence, annulations et réactivations.
 *
 * Calendrier utilisé : les samedis 04, 11, 18 et 25 janvier 2031.
 */
final class SalleDisponibiliteServiceTest extends TestCase
{
    /** @var list<Seance> */
    private array $seances = [];

    /** @var array<int, array<string, true>> annulations simulées [seanceId => [Y-m-d => true]] */
    private array $annulations = [];

    private int $effectif = 25;

    private SalleDisponibiliteService $service;
    private Salle $b101;
    private Salle $b102;
    private Salle $horsService;
    private Professeur $dupont;
    private Professeur $martin;
    private Groupe $g1;
    private Groupe $g2;
    private Matiere $maths;

    protected function setUp(): void
    {
        $this->b101 = $this->avecId((new Salle())->setNumero('B101')->setCapacite(30)->setDisponible(true), 1);
        $this->b102 = $this->avecId((new Salle())->setNumero('B102')->setCapacite(20)->setDisponible(true), 2);
        $this->horsService = $this->avecId((new Salle())->setNumero('C001')->setCapacite(50)->setDisponible(false), 3);
        $this->dupont = $this->avecId((new Professeur())->setNom('Dupont')->setPrenom('Jean')->setMatricule('P1'), 1);
        $this->martin = $this->avecId((new Professeur())->setNom('Martin')->setPrenom('Léa')->setMatricule('P2'), 2);
        $this->g1 = $this->avecId((new Groupe())->setNom('G1')->setNiveau('L1')->setFiliere('Info'), 1);
        $this->g2 = $this->avecId((new Groupe())->setNom('G2')->setNiveau('L1')->setFiliere('Info'), 2);
        $this->maths = $this->avecId((new Matiere())->setNom('Mathématiques')->setCode('M')->setCoefficient(1), 1);

        // Le repository renvoie toutes les séances : le service doit
        // lui-même vérifier jour, période et horaires.
        $seanceRepo = $this->createMock(SeanceRepository::class);
        $seanceRepo->method('findChevauchements')->willReturnCallback(fn () => $this->seances);

        $annulationRepo = $this->createMock(AnnulationSeanceRepository::class);
        $annulationRepo->method('findDatesAnnuleesParSeance')->willReturnCallback(
            fn (array $ids) => array_intersect_key($this->annulations, array_flip(array_filter($ids)))
        );

        $salleRepo = $this->createMock(SalleRepository::class);
        $salleRepo->method('findBy')->willReturnCallback(fn () => [$this->b101, $this->b102, $this->horsService]);

        $etudiantRepo = $this->createMock(EtudiantRepository::class);
        $etudiantRepo->method('count')->willReturnCallback(fn () => $this->effectif);

        $this->service = new SalleDisponibiliteService($seanceRepo, $annulationRepo, $salleRepo, $etudiantRepo);
    }

    // ---------------------------------------------------------------- chevauchements

    public function testChevauchementPartielMemeSalleEstUnConflit(): void
    {
        $this->seanceExistante(1, $this->b101, $this->dupont, $this->g1, '08:30', '10:00');

        $conflits = $this->service->trouverConflits(
            $this->creneau('09:00', '11:00', $this->b101, $this->martin, $this->g2)
        );

        self::assertCount(1, $conflits);
        self::assertSame([ConflitSeance::SALLE], $conflits[0]->ressources);
        self::assertSame(['2031-01-04', '2031-01-11', '2031-01-18', '2031-01-25'], $conflits[0]->dates);
    }

    public function testCreneauInclusDansUneSeanceEstUnConflit(): void
    {
        $this->seanceExistante(1, $this->b101, $this->dupont, $this->g1, '08:00', '12:00');

        self::assertCount(1, $this->service->trouverConflits(
            $this->creneau('09:00', '10:00', $this->b101, $this->martin, $this->g2)
        ));
    }

    public function testCreneauxAdjacentsNeSontPasEnConflit(): void
    {
        $this->seanceExistante(1, $this->b101, $this->dupont, $this->g1, '08:30', '10:00');

        self::assertSame([], $this->service->trouverConflits(
            $this->creneau('10:00', '11:30', $this->b101, $this->dupont, $this->g1)
        ));
    }

    public function testJourDifferentNEstPasUnConflit(): void
    {
        $this->seanceExistante(1, $this->b101, $this->dupont, $this->g1, '08:30', '10:00', 'Lundi', '2031-01-06', '2031-01-27');

        self::assertSame([], $this->service->trouverConflits(
            $this->creneau('08:30', '10:00', $this->b101, $this->dupont, $this->g1)
        ));
    }

    public function testPeriodesDisjointesNeSontPasEnConflit(): void
    {
        $this->seanceExistante(1, $this->b101, $this->dupont, $this->g1, '08:30', '10:00', 'Samedi', '2031-02-01', '2031-02-22');

        self::assertSame([], $this->service->trouverConflits(
            $this->creneau('08:30', '10:00', $this->b101, $this->dupont, $this->g1)
        ));
    }

    public function testPeriodeCommuneLimiteeAuxOccurrencesCommunes(): void
    {
        // Séance existante du 18/01 au 15/02 : seules 18/01 et 25/01 sont communes.
        $this->seanceExistante(1, $this->b101, $this->dupont, $this->g1, '08:30', '10:00', 'Samedi', '2031-01-18', '2031-02-15');

        $conflits = $this->service->trouverConflits($this->creneau('08:30', '10:00', $this->b101));

        self::assertSame(['2031-01-18', '2031-01-25'], $conflits[0]->dates);
    }

    public function testPeriodeCommuneSansJourConcerneNEstPasUnConflit(): void
    {
        // Périodes qui se recoupent du dimanche 05/01 au vendredi 10/01 : aucun samedi commun.
        $this->seanceExistante(1, $this->b101, $this->dupont, $this->g1, '08:30', '10:00', 'Samedi', '2030-12-01', '2031-01-10');

        self::assertSame([], $this->service->trouverConflits(
            $this->creneau('08:30', '10:00', $this->b101, null, null, '2031-01-05', '2031-01-31')
        ));
    }

    public function testMemeProfesseurEtMemeGroupeSontDetectesAvecMessagesPrecis(): void
    {
        $this->seanceExistante(1, $this->b102, $this->dupont, $this->g1, '08:30', '10:00');

        $conflits = $this->service->trouverConflits(
            $this->creneau('09:00', '10:30', $this->b101, $this->dupont, $this->g1)
        );

        self::assertCount(1, $conflits);
        self::assertSame([ConflitSeance::PROFESSEUR, ConflitSeance::GROUPE], $conflits[0]->ressources);

        $messages = $this->service->messagesErreur($conflits);
        self::assertSame(['professeur', 'groupe'], array_keys($messages));
        self::assertStringContainsString('Le professeur Dupont Jean a déjà cours le 04/01/2031, 11/01/2031, 18/01/2031 et 1 autre(s) date(s)', $messages['professeur'][0]);
        self::assertStringContainsString('Mathématiques', $messages['professeur'][0]);
        self::assertStringContainsString('Le groupe G1 a déjà cours', $messages['groupe'][0]);
    }

    public function testAucuneRessourceCommuneNEstPasUnConflit(): void
    {
        $this->seanceExistante(1, $this->b101, $this->dupont, $this->g1, '08:30', '10:00');

        self::assertSame([], $this->service->trouverConflits(
            $this->creneau('08:30', '10:00', $this->b102, $this->martin, $this->g2)
        ));
    }

    public function testLaSeanceModifieeNeSeBloquePasElleMeme(): void
    {
        $this->seanceExistante(7, $this->b101, $this->dupont, $this->g1, '08:30', '10:00');

        self::assertSame([], $this->service->trouverConflits(
            $this->creneau('09:00', '10:30', $this->b101, $this->dupont, $this->g1, seanceId: 7)
        ));
    }

    // ---------------------------------------------------------------- annulations / réactivations

    public function testOccurrencesToutesAnnuleesNeBloquentPlus(): void
    {
        $this->seanceExistante(1, $this->b101, $this->dupont, $this->g1, '08:30', '10:00', 'Samedi', '2031-01-04', '2031-01-04');
        $this->annulations[1] = ['2031-01-04' => true];

        $creneau = $this->creneau('08:30', '10:00', $this->b101, $this->dupont, $this->g1, '2031-01-04', '2031-01-04');

        self::assertSame([], $this->service->trouverConflits($creneau));
        self::assertTrue($this->service->estDisponible(
            $this->b101,
            new \DateTimeImmutable('2031-01-04'),
            new \DateTimeImmutable('09:00'),
            new \DateTimeImmutable('09:30')
        ));
    }

    public function testUneOccurrenceAnnuleeSurQuatreMaintientLeConflitSurLesAutres(): void
    {
        $this->seanceExistante(1, $this->b101, $this->dupont, $this->g1, '08:30', '10:00');
        $this->annulations[1] = ['2031-01-11' => true];

        $conflits = $this->service->trouverConflits($this->creneau('08:30', '10:00', $this->b101));

        self::assertCount(1, $conflits);
        self::assertSame(['2031-01-04', '2031-01-18', '2031-01-25'], $conflits[0]->dates);
    }

    public function testCreneauLimiteALaDateAnnuleeEstLibre(): void
    {
        $this->seanceExistante(1, $this->b101, $this->dupont, $this->g1, '08:30', '10:00');
        $this->annulations[1] = ['2031-01-11' => true];

        self::assertSame([], $this->service->trouverConflits(
            $this->creneau('08:30', '10:00', $this->b101, null, null, '2031-01-11', '2031-01-11')
        ));
    }

    public function testReactivationRestaureLeConflit(): void
    {
        $this->seanceExistante(1, $this->b101, $this->dupont, $this->g1, '08:30', '10:00', 'Samedi', '2031-01-04', '2031-01-04');
        $creneau = $this->creneau('09:00', '09:30', $this->b101, null, null, '2031-01-04', '2031-01-04');

        $this->annulations[1] = ['2031-01-04' => true];
        self::assertSame([], $this->service->trouverConflits($creneau), 'annulée : libre');

        unset($this->annulations[1]); // réactivation = suppression de l'AnnulationSeance
        $conflits = $this->service->trouverConflits($creneau);
        self::assertCount(1, $conflits, 'réactivée : de nouveau occupée');
        self::assertSame(['2031-01-04'], $conflits[0]->dates);
        self::assertFalse($this->service->estDisponible(
            $this->b101,
            new \DateTimeImmutable('2031-01-04'),
            new \DateTimeImmutable('09:00'),
            new \DateTimeImmutable('09:30')
        ));
    }

    public function testOccurrenceAnnuleeDeLaSeanceModifieeNeCreePasDeConflit(): void
    {
        // Séance 1 existante sur tout janvier ; séance 2 (en modification)
        // est annulée le 04/01 et ne dure que ce jour-là.
        $this->seanceExistante(1, $this->b101, $this->dupont, $this->g1, '08:30', '10:00');
        $this->annulations[2] = ['2031-01-04' => true];

        self::assertSame([], $this->service->trouverConflits(
            $this->creneau('08:30', '10:00', $this->b101, null, null, '2031-01-04', '2031-01-04', seanceId: 2)
        ));
    }

    // ---------------------------------------------------------------- analyse des salles

    public function testAnalyseDesSallesStatutsCapaciteEtRaisons(): void
    {
        $this->seanceExistante(1, $this->b101, $this->dupont, $this->g1, '08:30', '10:00');
        $this->effectif = 25;

        $analyse = $this->service->analyser($this->creneau('09:00', '10:00', null, $this->martin, $this->g2));
        $parNumero = [];
        foreach ($analyse['salles'] as $d) {
            $parNumero[$d->salle->getNumero()] = $d;
        }

        self::assertTrue($parNumero['B101']->estOccupee());
        self::assertFalse($parNumero['B101']->estDisponible());
        self::assertStringContainsString('Occupée par Mathématiques – groupe G1', $parNumero['B101']->raisons()[0]);

        self::assertTrue($parNumero['B102']->estDisponible());
        self::assertFalse($parNumero['B102']->capaciteSuffisante(), '20 places < 25 étudiants');
        self::assertTrue($parNumero['B101']->capaciteSuffisante());

        self::assertTrue($parNumero['C001']->estHorsService());
        self::assertFalse($parNumero['C001']->estDisponible());
        self::assertSame(['Salle marquée indisponible (hors service).'], $parNumero['C001']->raisons());

        // Ni le professeur ni le groupe ne sont pris : aucun conflit propre au créneau.
        self::assertSame([], $analyse['conflits']);
    }

    public function testAnalyseIgnoreLesOccurrencesAnnulees(): void
    {
        $this->seanceExistante(1, $this->b101, $this->dupont, $this->g1, '08:30', '10:00', 'Samedi', '2031-01-04', '2031-01-04');
        $this->annulations[1] = ['2031-01-04' => true];

        $analyse = $this->service->analyser(
            $this->creneau('08:30', '10:00', null, null, null, '2031-01-04', '2031-01-04')
        );

        self::assertTrue($analyse['salles'][0]->estDisponible(), 'B101 libérée par l’annulation');
    }

    public function testAnalyseRemonteLesConflitsProfesseurEtGroupe(): void
    {
        $this->seanceExistante(1, $this->b101, $this->dupont, $this->g1, '08:30', '10:00');

        $analyse = $this->service->analyser($this->creneau('09:00', '10:00', $this->b102, $this->dupont, $this->g2));

        self::assertCount(1, $analyse['conflits']);
        self::assertSame([ConflitSeance::PROFESSEUR], $analyse['conflits'][0]->ressources);
    }

    public function testCreneauInvalideEstRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->creneau('10:00', '09:00');
    }

    // ---------------------------------------------------------------- outils

    private function creneau(
        string $debut,
        string $fin,
        ?Salle $salle = null,
        ?Professeur $professeur = null,
        ?Groupe $groupe = null,
        string $dateDebut = '2031-01-04',
        string $dateFin = '2031-01-25',
        ?int $seanceId = null,
    ): CreneauSeance {
        return new CreneauSeance(
            'Samedi',
            new \DateTimeImmutable('1970-01-01 ' . $debut),
            new \DateTimeImmutable('1970-01-01 ' . $fin),
            new \DateTimeImmutable($dateDebut),
            new \DateTimeImmutable($dateFin),
            $salle,
            $professeur,
            $groupe,
            $seanceId,
        );
    }

    private function seanceExistante(
        int $id,
        Salle $salle,
        Professeur $professeur,
        Groupe $groupe,
        string $debut,
        string $fin,
        string $jour = 'Samedi',
        string $dateDebut = '2031-01-04',
        string $dateFin = '2031-01-25',
    ): Seance {
        $seance = (new Seance())
            ->setMatiere($this->maths)
            ->setSalle($salle)
            ->setProfesseur($professeur)
            ->setGroupe($groupe)
            ->setJourSemaine($jour)
            ->setHeureDebut(new \DateTimeImmutable('1970-01-01 ' . $debut))
            ->setHeureFin(new \DateTimeImmutable('1970-01-01 ' . $fin))
            ->setDateDebut(new \DateTimeImmutable($dateDebut))
            ->setDateFin(new \DateTimeImmutable($dateFin));

        $this->seances[] = $this->avecId($seance, $id);

        return $seance;
    }

    /**
     * @template T of object
     * @param T $entite
     * @return T
     */
    private function avecId(object $entite, int $id): object
    {
        (new \ReflectionProperty($entite, 'id'))->setValue($entite, $id);

        return $entite;
    }
}
