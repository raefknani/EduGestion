<?php

namespace App\Tests\Controller;

use App\Entity\AnnulationSeance;
use App\Entity\Etudiant;
use App\Entity\Groupe;
use App\Entity\Matiere;
use App\Entity\Professeur;
use App\Entity\Salle;
use App\Entity\Seance;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Emplois du temps des trois rôles (base de test, données annulées après chaque test).
 * Semaine testée : lundi 06/01/2031 → samedi 11/01/2031.
 */
final class EmploiDuTempsControllerTest extends WebTestCase
{
    private const SEMAINE = '2031-01-08';

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    /** @var array<string, object> */
    private array $r = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        try {
            $this->em->getConnection()->executeQuery('SELECT 1 FROM seance LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Base de test indisponible : ' . $e->getMessage());
        }

        $this->client->disableReboot();
        $this->em->getConnection()->beginTransaction();

        $u = 'ZZT' . random_int(1000, 9999);
        $this->r = [
            'salle' => (new Salle())->setNumero("$u-B101")->setCapacite(30)->setDisponible(true),
            'g1' => (new Groupe())->setNom("$u-G1")->setNiveau('L2')->setFiliere('Informatique'),
            'g2' => (new Groupe())->setNom("$u-G2")->setNiveau('L2')->setFiliere('Informatique'),
            'uProf' => (new User())->setEmail("$u-prof@test.local")->setRoles(['ROLE_PROFESSOR'])->setPassword('x'),
            'uAutreProf' => (new User())->setEmail("$u-prof2@test.local")->setRoles(['ROLE_PROFESSOR'])->setPassword('x'),
            'uEtudiant' => (new User())->setEmail("$u-etu@test.local")->setRoles(['ROLE_STUDENT'])->setPassword('x'),
            'uAdmin' => (new User())->setEmail("$u-admin@test.local")->setRoles(['ROLE_ADMIN'])->setPassword('x'),
            'algo' => (new Matiere())->setNom("Algorithmique $u")->setCode("$u-A")->setCoefficient(2),
            'reseaux' => (new Matiere())->setNom("Réseaux $u")->setCode("$u-R")->setCoefficient(1),
            'bdd' => (new Matiere())->setNom("Bases de données $u")->setCode("$u-B")->setCoefficient(1),
            'futur' => (new Matiere())->setNom("Cours futur $u")->setCode("$u-F")->setCoefficient(1),
        ];
        $this->r['prof'] = (new Professeur())->setNom('Durand')->setPrenom('Alice')->setMatricule("$u-P1")->setUser($this->r['uProf']);
        $this->r['autreProf'] = (new Professeur())->setNom('Petit')->setPrenom('Marc')->setMatricule("$u-P2")->setUser($this->r['uAutreProf']);
        $this->r['etudiant'] = (new Etudiant())->setNom('Martin')->setPrenom('Sami')->setMatricule("$u-E1")
            ->setGroupe($this->r['g1'])->setUser($this->r['uEtudiant']);

        foreach ($this->r as $o) {
            $this->em->persist($o);
        }

        // G1 / Durand : lundi algo (annulée le 06/01), mercredi réseaux.
        $this->r['sAlgo'] = $this->seance('algo', 'prof', 'g1', 'Lundi', '08:30', '10:00');
        $this->r['sReseaux'] = $this->seance('reseaux', 'prof', 'g1', 'Mercredi', '14:00', '15:30');
        // G2 / Petit : mardi BDD — ne doit apparaître ni pour l'étudiant de G1 ni pour Durand.
        $this->r['sBdd'] = $this->seance('bdd', 'autreProf', 'g2', 'Mardi', '10:00', '12:00');
        // G1 / Durand mais commence après la semaine testée.
        $this->seance('futur', 'prof', 'g1', 'Jeudi', '08:00', '09:00', '2031-02-01');

        $this->em->persist((new AnnulationSeance())
            ->setSeance($this->r['sAlgo'])
            ->setDateAnnulation(new \DateTimeImmutable('2031-01-06'))
            ->setMotif('Jury de soutenance'));

        $this->em->flush();
    }

    protected function tearDown(): void
    {
        if (isset($this->em) && $this->em->getConnection()->isTransactionActive()) {
            $this->em->getConnection()->rollBack();
        }

        parent::tearDown();
    }

    public function testEtudiantVoitSonGroupeAvecAnnulationEtMotif(): void
    {
        $this->client->loginUser($this->r['uEtudiant']);
        $crawler = $this->client->request('GET', '/student', ['week' => self::SEMAINE]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.edt-periode', 'Semaine du 6 au 11 janvier 2031');
        self::assertSelectorTextContains('.edt-profil-nom', 'Sami Martin');

        $html = $this->client->getResponse()->getContent();
        self::assertStringContainsString($this->r['algo']->getNom(), $html);
        self::assertStringContainsString($this->r['reseaux']->getNom(), $html);
        self::assertStringNotContainsString($this->r['bdd']->getNom(), $html, 'séance d’un autre groupe');
        self::assertStringNotContainsString($this->r['futur']->getNom(), $html, 'séance pas encore commencée');

        $annulee = $crawler->filter('.edt-seance--annulee');
        self::assertCount(1, $annulee);
        self::assertStringContainsString($this->r['algo']->getNom(), $annulee->text());
        self::assertStringContainsString('Annulée', $annulee->text());
        self::assertStringContainsString('Motif : Jury de soutenance', $annulee->text());

        // L'étudiant voit le professeur et la salle, pas son propre groupe.
        $active = $crawler->filter('.edt-seance:not(.edt-seance--annulee)');
        self::assertStringContainsString('Alice Durand', $active->text());
        self::assertStringContainsString($this->r['salle']->getNumero(), $active->text());
        self::assertStringNotContainsString('Groupe', $active->filter('.edt-seance-details')->text());

        self::assertSelectorTextContains('.edt-stats', '1 séance programmée');
        self::assertSelectorTextContains('.edt-stats-annulees', '1 annulée');
        self::assertSelectorNotExists('.edt-seance-action', 'pas d’actions de gestion');
    }

    public function testSemaineSuivanteNAffichePlusLAnnulation(): void
    {
        $this->client->loginUser($this->r['uEtudiant']);
        $crawler = $this->client->request('GET', '/student', ['week' => '2031-01-13']);

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('.edt-seance--annulee'));
        self::assertCount(2, $crawler->filter('.edt-seance'));

        $lienPrecedent = $crawler->filter('.edt-nav a')->first()->attr('href');
        self::assertStringContainsString('week=2031-01-06', $lienPrecedent);
    }

    public function testProfesseurVoitUniquementSesSeances(): void
    {
        $this->client->loginUser($this->r['uProf']);
        $crawler = $this->client->request('GET', '/professor', ['week' => self::SEMAINE]);

        self::assertResponseIsSuccessful();
        $html = $this->client->getResponse()->getContent();
        self::assertStringContainsString($this->r['algo']->getNom(), $html);
        self::assertStringContainsString($this->r['reseaux']->getNom(), $html);
        self::assertStringNotContainsString($this->r['bdd']->getNom(), $html);

        // Le professeur voit le groupe et la salle.
        self::assertStringContainsString($this->r['g1']->getNom(), $crawler->filter('.edt-seance')->first()->text());
        self::assertStringContainsString('Motif : Jury de soutenance', $crawler->filter('.edt-seance--annulee')->text());
    }

    public function testAutreProfesseurNeVoitPasLesSeancesDeDurand(): void
    {
        $this->client->loginUser($this->r['uAutreProf']);
        $this->client->request('GET', '/professor', ['week' => self::SEMAINE]);

        $html = $this->client->getResponse()->getContent();
        self::assertStringContainsString($this->r['bdd']->getNom(), $html);
        self::assertStringNotContainsString($this->r['algo']->getNom(), $html);
    }

    public function testAdminFiltreParGroupeEtConserveLeFiltreEnNavigation(): void
    {
        $this->client->loginUser($this->r['uAdmin']);
        $crawler = $this->client->request('GET', '/admin/emploi-du-temps', [
            'week' => self::SEMAINE,
            'groupe' => $this->r['g2']->getId(),
        ]);

        self::assertResponseIsSuccessful();
        $html = $this->client->getResponse()->getContent();
        self::assertStringContainsString($this->r['bdd']->getNom(), $html);
        self::assertStringNotContainsString($this->r['algo']->getNom(), $html);

        $suivante = $crawler->filter('.edt-nav a')->last()->attr('href');
        self::assertStringContainsString('groupe=' . $this->r['g2']->getId(), $suivante);
        self::assertStringContainsString('week=2031-01-13', $suivante);

        // Actions de gestion : modifier la séance, annuler l'occurrence (date pré-remplie).
        self::assertSelectorExists(sprintf('a[href="/admin/seances/%d/edit"]', $this->r['sBdd']->getId()));
        self::assertSelectorExists(sprintf('a[href="/admin/seances/%d/annuler?date=2031-01-07"]', $this->r['sBdd']->getId()));
    }

    public function testAdminVoitToutEtNePeutPasAnnulerUneOccurrenceDejaAnnulee(): void
    {
        $this->client->loginUser($this->r['uAdmin']);
        $crawler = $this->client->request('GET', '/admin/emploi-du-temps', [
            'week' => self::SEMAINE,
            'salle' => $this->r['salle']->getId(),
        ]);

        self::assertResponseIsSuccessful();
        self::assertCount(3, $crawler->filter('.edt-seance'));
        self::assertCount(0, $crawler->filter('.edt-seance--annulee .edt-seance-action'));
    }

    public function testRolesCloisonnes(): void
    {
        $this->client->loginUser($this->r['uEtudiant']);
        $this->client->request('GET', '/admin/emploi-du-temps');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/professor');
        self::assertResponseStatusCodeSame(403);
    }

    private function seance(
        string $matiere,
        string $prof,
        string $groupe,
        string $jour,
        string $debut,
        string $fin,
        string $dateDebut = '2030-09-01',
        string $dateFin = '2031-06-30'
    ): Seance {
        $seance = (new Seance())
            ->setMatiere($this->r[$matiere])->setProfesseur($this->r[$prof])
            ->setGroupe($this->r[$groupe])->setSalle($this->r['salle'])
            ->setJourSemaine($jour)
            ->setHeureDebut(new \DateTimeImmutable('1970-01-01 ' . $debut))
            ->setHeureFin(new \DateTimeImmutable('1970-01-01 ' . $fin))
            ->setDateDebut(new \DateTimeImmutable($dateDebut))
            ->setDateFin(new \DateTimeImmutable($dateFin));

        $this->em->persist($seance);

        return $seance;
    }
}
