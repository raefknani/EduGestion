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
use App\Service\CreneauSeance;
use App\Service\SalleDisponibiliteService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Vérifie les requêtes SQL réelles (base de test) : chaque test tourne dans
 * une transaction annulée à la fin, aucune donnée n'est conservée.
 *
 * Préparation (une fois) :
 *   php bin/console doctrine:database:create --env=test
 *   php bin/console doctrine:schema:create --env=test
 */
final class SalleDisponibiliteServiceIntegrationTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private SalleDisponibiliteService $service;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();

        $this->em = $container->get(EntityManagerInterface::class);

        try {
            $this->em->getConnection()->executeQuery('SELECT 1 FROM seance LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Base de test indisponible : ' . $e->getMessage());
        }

        $this->em->getConnection()->beginTransaction();
        $this->service = $container->get(SalleDisponibiliteService::class);
    }

    protected function tearDown(): void
    {
        if (isset($this->em) && $this->em->getConnection()->isTransactionActive()) {
            $this->em->getConnection()->rollBack();
        }

        parent::tearDown();
    }

    public function testChevauchementAnnulationEtReactivationEnBase(): void
    {
        [$salle, $autreSalle, $prof, $autreProf, $groupe, $autreGroupe, $matiere] = $this->referentiel();

        // Séance existante : samedis de janvier 2031, 08:30-10:00.
        $existante = $this->seance($matiere, $salle, $prof, $groupe, '08:30', '10:00', '2031-01-04', '2031-01-25');

        // Même salle, chevauchement 09:00-11:00 → conflit sur les 4 samedis.
        $creneau = new CreneauSeance(
            'Samedi',
            new \DateTimeImmutable('1970-01-01 09:00'),
            new \DateTimeImmutable('1970-01-01 11:00'),
            new \DateTimeImmutable('2031-01-04'),
            new \DateTimeImmutable('2031-01-25'),
            $salle,
            $autreProf,
            $autreGroupe,
        );
        $conflits = $this->service->trouverConflits($creneau);
        self::assertCount(1, $conflits);
        self::assertSame($existante->getId(), $conflits[0]->seance->getId());
        self::assertCount(4, $conflits[0]->dates);

        // Créneau sans ressource commune → pas de conflit (filtrage SQL).
        self::assertSame([], $this->service->trouverConflits(new CreneauSeance(
            'Samedi',
            new \DateTimeImmutable('1970-01-01 09:00'),
            new \DateTimeImmutable('1970-01-01 11:00'),
            new \DateTimeImmutable('2031-01-04'),
            new \DateTimeImmutable('2031-01-25'),
            $autreSalle,
            $autreProf,
            $autreGroupe,
        )));

        // Créneau adjacent (10:00) → pas de conflit (comparaison TIME stricte en SQL).
        self::assertSame([], $this->service->trouverConflits(new CreneauSeance(
            'Samedi',
            new \DateTimeImmutable('1970-01-01 10:00'),
            new \DateTimeImmutable('1970-01-01 11:00'),
            new \DateTimeImmutable('2031-01-04'),
            new \DateTimeImmutable('2031-01-25'),
            $salle,
        )));

        // Annulation de toutes les occurrences sauf le 18/01.
        foreach (['2031-01-04', '2031-01-11', '2031-01-25'] as $date) {
            $this->em->persist(
                (new AnnulationSeance())->setSeance($existante)->setDateAnnulation(new \DateTimeImmutable($date))
            );
        }
        $this->em->flush();

        $conflits = $this->service->trouverConflits($creneau);
        self::assertSame(['2031-01-18'], $conflits[0]->dates, 'seule l’occurrence active bloque');

        // Annulation de la dernière occurrence active → libre.
        $derniere = (new AnnulationSeance())->setSeance($existante)->setDateAnnulation(new \DateTimeImmutable('2031-01-18'));
        $this->em->persist($derniere);
        $this->em->flush();
        self::assertSame([], $this->service->trouverConflits($creneau));
        self::assertTrue($this->service->estDisponible(
            $salle,
            new \DateTimeImmutable('2031-01-18'),
            new \DateTimeImmutable('09:00'),
            new \DateTimeImmutable('09:30')
        ));

        // Réactivation du 18/01 → conflit restauré.
        $this->em->remove($derniere);
        $this->em->flush();
        $conflits = $this->service->trouverConflits($creneau);
        self::assertSame(['2031-01-18'], $conflits[0]->dates);
        self::assertFalse($this->service->estDisponible(
            $salle,
            new \DateTimeImmutable('2031-01-18'),
            new \DateTimeImmutable('09:00'),
            new \DateTimeImmutable('09:30')
        ));
    }

    public function testRequetesGroupeesSurUnLongSemestre(): void
    {
        [$salle, , $prof, , $groupe, , $matiere] = $this->referentiel();

        // 5 séances sur un semestre entier (≈ 26 semaines), même salle.
        for ($i = 0; $i < 5; ++$i) {
            $this->seance($matiere, $salle, $prof, $groupe, sprintf('%02d:00', 8 + $i), sprintf('%02d:00', 9 + $i), '2031-01-04', '2031-06-28');
        }
        $this->em->clear();

        $seanceRepo = static::getContainer()->get(SeanceRepository::class);
        $annulationRepo = static::getContainer()->get(AnnulationSeanceRepository::class);

        $creneau = new CreneauSeance(
            'Samedi',
            new \DateTimeImmutable('1970-01-01 08:00'),
            new \DateTimeImmutable('1970-01-01 13:00'),
            new \DateTimeImmutable('2031-01-04'),
            new \DateTimeImmutable('2031-06-28'),
            $this->em->getRepository(Salle::class)->find($salle->getId()),
        );

        // Les deux requêtes de base renvoient tout ce qu'il faut en une fois.
        $seances = $seanceRepo->findChevauchements($creneau, $creneau->salle);
        self::assertCount(5, $seances);
        $dates = $annulationRepo->findDatesAnnuleesParSeance(
            array_map(static fn (Seance $s) => $s->getId(), $seances),
            $creneau->dateDebut,
            $creneau->dateFin
        );
        self::assertSame([], $dates);

        $conflits = $this->service->trouverConflits($creneau);
        self::assertCount(5, $conflits);
        self::assertCount(26, $conflits[0]->dates, '26 samedis entre le 04/01 et le 28/06/2031');
    }

    /** @return array{Salle, Salle, Professeur, Professeur, Groupe, Groupe, Matiere} */
    private function referentiel(): array
    {
        $u = 'ZZT' . random_int(1000, 9999);
        $objets = [
            (new Salle())->setNumero("$u-S1")->setCapacite(30)->setDisponible(true),
            (new Salle())->setNumero("$u-S2")->setCapacite(30)->setDisponible(true),
            (new Professeur())->setNom($u)->setPrenom('P1')->setMatricule("$u-P1"),
            (new Professeur())->setNom($u)->setPrenom('P2')->setMatricule("$u-P2"),
            (new Groupe())->setNom("$u-G1")->setNiveau('L1')->setFiliere('Info'),
            (new Groupe())->setNom("$u-G2")->setNiveau('L1')->setFiliere('Info'),
            (new Matiere())->setNom($u)->setCode($u)->setCoefficient(1),
        ];

        foreach ($objets as $o) {
            $this->em->persist($o);
        }
        $this->em->flush();

        return $objets;
    }

    private function seance(
        Matiere $matiere,
        Salle $salle,
        Professeur $prof,
        Groupe $groupe,
        string $debut,
        string $fin,
        string $dateDebut,
        string $dateFin
    ): Seance {
        $seance = (new Seance())
            ->setMatiere($matiere)->setSalle($salle)->setProfesseur($prof)->setGroupe($groupe)
            ->setJourSemaine('Samedi')
            ->setHeureDebut(new \DateTimeImmutable('1970-01-01 ' . $debut))
            ->setHeureFin(new \DateTimeImmutable('1970-01-01 ' . $fin))
            ->setDateDebut(new \DateTimeImmutable($dateDebut))
            ->setDateFin(new \DateTimeImmutable($dateFin));

        $this->em->persist($seance);
        $this->em->flush();

        return $seance;
    }
}
