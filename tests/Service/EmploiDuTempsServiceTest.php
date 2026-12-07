<?php

namespace App\Tests\Service;

use App\Entity\AnnulationSeance;
use App\Entity\Groupe;
use App\Entity\Matiere;
use App\Entity\Professeur;
use App\Entity\Salle;
use App\Entity\Seance;
use App\Repository\AnnulationSeanceRepository;
use App\Repository\SeanceRepository;
use App\Service\EmploiDuTempsService;
use PHPUnit\Framework\TestCase;

/**
 * Semaine de référence : lundi 06/01/2031 → samedi 11/01/2031.
 */
final class EmploiDuTempsServiceTest extends TestCase
{
    /** @var list<Seance> */
    private array $seances = [];

    /** @var list<AnnulationSeance> */
    private array $annulations = [];
    /** @var array<int, array<string, true>> */
    private array $datesAnnulees = [];

    private EmploiDuTempsService $service;
    private \DateTimeImmutable $lundi;
    private int $prochainId = 1;

    protected function setUp(): void
    {
        $seanceRepo = $this->createMock(SeanceRepository::class);
        $seanceRepo->method('findPourPeriode')->willReturnCallback(fn () => $this->seances);

        $annulationRepo = $this->createMock(AnnulationSeanceRepository::class);
        $annulationRepo->method('findParSeancesEtPeriode')->willReturnCallback(fn () => $this->annulations);
        $annulationRepo->method('findDatesAnnuleesParSeance')->willReturnCallback(fn () => $this->datesAnnulees);

        $this->service = new EmploiDuTempsService($seanceRepo, $annulationRepo);
        $this->lundi = new \DateTimeImmutable('2031-01-06');
    }

    public function testLundiDeLaSemaineDemandee(): void
    {
        self::assertSame('2031-01-06', $this->service->lundi('2031-01-08')->format('Y-m-d'), 'mercredi');
        self::assertSame('2031-01-06', $this->service->lundi('2031-01-12')->format('Y-m-d'), 'dimanche');
        self::assertSame('2031-01-06', $this->service->lundi('2031-01-06')->format('Y-m-d'), 'lundi');

        $aujourdhui = new \DateTimeImmutable('2031-01-09');
        self::assertSame('2031-01-06', $this->service->lundi('', $aujourdhui)->format('Y-m-d'), 'vide');
        self::assertSame('2031-01-06', $this->service->lundi('2031-02-30', $aujourdhui)->format('Y-m-d'), 'date invalide');
        self::assertSame('2031-01-06', $this->service->lundi('n’importe quoi', $aujourdhui)->format('Y-m-d'));
    }

    public function testSemaineDuLundiAuSamediAvecNavigation(): void
    {
        $edt = $this->service->semaine($this->lundi, aujourdhui: new \DateTimeImmutable('2031-01-08'));

        self::assertSame(['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'], array_column($edt['jours'], 'nom'));
        self::assertSame('2031-01-11', $edt['fin']->format('Y-m-d'));
        self::assertSame('2030-12-30', $edt['precedente']);
        self::assertSame('2031-01-13', $edt['suivante']);
        self::assertTrue($edt['estSemaineCourante']);
        self::assertTrue($edt['jours'][2]['estAujourdhui']);
        self::assertFalse($edt['jours'][0]['estAujourdhui']);
    }

    public function testSeancePlaceeSurSonJourUniquement(): void
    {
        $this->seance('Mardi', '08:30', '10:00');

        $edt = $this->service->semaine($this->lundi);

        self::assertCount(0, $edt['jours'][0]['occurrences']);
        self::assertCount(1, $edt['jours'][1]['occurrences']);
        self::assertSame('2031-01-07', $edt['jours'][1]['occurrences'][0]['date']->format('Y-m-d'));
        self::assertSame(1, $edt['total']);
    }

    public function testDatesDeDebutEtDeFinRespectees(): void
    {
        // Commence le mercredi 08/01 → présente ; commence le 09/01 (jeudi suivant le mercredi) → absente.
        $this->seance('Mercredi', '08:00', '09:00', '2031-01-08', '2031-03-01');
        $this->seance('Mercredi', '10:00', '11:00', '2031-01-09', '2031-03-01');
        // Se termine le jeudi 09/01 → présente ; s'est terminée le 08/01 → absente.
        $this->seance('Jeudi', '08:00', '09:00', '2030-09-01', '2031-01-09');
        $this->seance('Jeudi', '10:00', '11:00', '2030-09-01', '2031-01-08');

        $edt = $this->service->semaine($this->lundi);

        self::assertSame(['08:00'], $this->heures($edt['jours'][2]['occurrences']));
        self::assertSame(['08:00'], $this->heures($edt['jours'][3]['occurrences']));
        self::assertSame(2, $edt['total']);
    }

    public function testOccurrenceAnnuleeAvecMotif(): void
    {
        $annulee = $this->seance('Lundi', '08:30', '10:00');
        $active = $this->seance('Lundi', '10:15', '11:45');
        $this->annulations[] = (new AnnulationSeance())
            ->setSeance($annulee)
            ->setDateAnnulation(new \DateTimeImmutable('2031-01-06'))
            ->setMotif('Professeur absent');
        // Annulation d'une autre semaine : ignorée.
        $this->annulations[] = (new AnnulationSeance())
            ->setSeance($active)
            ->setDateAnnulation(new \DateTimeImmutable('2031-01-13'));

        $edt = $this->service->semaine($this->lundi);
        [$o1, $o2] = $edt['jours'][0]['occurrences'];

        self::assertTrue($o1['estAnnulee']);
        self::assertSame('Professeur absent', $o1['annulation']->getMotif());
        self::assertFalse($o2['estAnnulee']);
        self::assertNull($o2['annulation']);
        self::assertSame(2, $edt['total']);
        self::assertSame(1, $edt['annulees']);
    }

    public function testProchainesSeancesExclutLesOccurrencesPasseesEtAnnulees(): void
    {
        $passee = $this->seance('Lundi', '08:00', '09:00', '2031-01-06', '2031-01-06');
        $annulee = $this->seance('Lundi', '12:00', '13:00', '2031-01-06', '2031-01-06');
        $aVenir = $this->seance('Mardi', '09:00', '10:00', '2031-01-07', '2031-01-07');
        $this->datesAnnulees[$annulee->getId()]['2031-01-06'] = true;

        $prochaines = $this->service->prochainesSeances(
            new \DateTimeImmutable('2031-01-06 09:00'),
            limite: 5
        );

        self::assertCount(1, $prochaines);
        self::assertSame($aVenir, $prochaines[0]['seance']);
        self::assertSame('2031-01-07', $prochaines[0]['date']->format('Y-m-d'));
        self::assertNotContains($passee, array_column($prochaines, 'seance'));
        self::assertNotContains($annulee, array_column($prochaines, 'seance'));
    }

    public function testSeancesQuiSeChevauchentSontPlaceesCoteACote(): void
    {
        $this->seance('Vendredi', '08:00', '10:00');
        $this->seance('Vendredi', '09:00', '11:00');
        $this->seance('Vendredi', '09:30', '10:30');
        $this->seance('Vendredi', '14:00', '15:00');

        $occ = $this->service->semaine($this->lundi)['jours'][4]['occurrences'];

        self::assertSame([0, 1, 2, 0], array_column($occ, 'colonne'));
        self::assertSame([3, 3, 3, 1], array_column($occ, 'colonnes'));
    }

    public function testColonneLibereeEstReutilisee(): void
    {
        $this->seance('Vendredi', '08:00', '09:00');
        $this->seance('Vendredi', '08:30', '10:00');
        $this->seance('Vendredi', '09:00', '09:30'); // reprend la colonne 0

        $occ = $this->service->semaine($this->lundi)['jours'][4]['occurrences'];

        self::assertSame([0, 1, 0], array_column($occ, 'colonne'));
        self::assertSame([2, 2, 2], array_column($occ, 'colonnes'));
    }

    public function testPlageHoraireEtPositions(): void
    {
        $this->seance('Lundi', '08:00', '09:00');

        $edt = $this->service->semaine($this->lundi);
        self::assertSame(8 * 60, $edt['heureMin']);
        self::assertSame(18 * 60, $edt['heureMax']);
        self::assertSame(range(8, 17), $edt['heures']);
        self::assertEquals(0, $edt['jours'][0]['occurrences'][0]['haut']);
        self::assertEquals(10, $edt['jours'][0]['occurrences'][0]['hauteur']);

        // Une séance tôt le matin / tard le soir élargit la plage.
        $this->seance('Samedi', '07:30', '09:00');
        $this->seance('Samedi', '18:00', '19:15');

        $edt = $this->service->semaine($this->lundi);
        self::assertSame(7 * 60, $edt['heureMin']);
        self::assertSame(20 * 60, $edt['heureMax']);
        self::assertSame(range(7, 19), $edt['heures']);
    }

    public function testCouleurStableParMatiere(): void
    {
        $a = $this->seance('Lundi', '08:00', '09:00');
        $b = $this->seance('Mardi', '08:00', '09:00');
        $b->setMatiere($a->getMatiere());

        $edt = $this->service->semaine($this->lundi);

        self::assertSame(
            $edt['jours'][0]['occurrences'][0]['couleur'],
            $edt['jours'][1]['occurrences'][0]['couleur']
        );
    }

    /** @return list<string> */
    private function heures(array $occurrences): array
    {
        return array_map(static fn (array $o) => $o['seance']->getHeureDebut()->format('H:i'), $occurrences);
    }

    private function seance(
        string $jour,
        string $debut,
        string $fin,
        string $dateDebut = '2030-09-01',
        string $dateFin = '2031-06-30'
    ): Seance {
        $id = $this->prochainId++;

        $seance = (new Seance())
            ->setMatiere($this->avecId((new Matiere())->setNom("Matière $id")->setCode("M$id")->setCoefficient(1), $id))
            ->setProfesseur((new Professeur())->setNom('Prof')->setPrenom('P')->setMatricule("P$id"))
            ->setGroupe((new Groupe())->setNom('G')->setNiveau('L1')->setFiliere('Info'))
            ->setSalle((new Salle())->setNumero('S')->setCapacite(30)->setDisponible(true))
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
