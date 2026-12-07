<?php

namespace App\Tests\Controller;

use App\Entity\AnnulationSeance;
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
 * Tests fonctionnels de l'interface : panneau de disponibilité et
 * messages d'erreur du formulaire de séance (base de test, données annulées).
 */
final class SeanceDisponibiliteControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    /** @var array<string, object> */
    private array $ref = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        try {
            $this->em->getConnection()->executeQuery('SELECT 1 FROM seance LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Base de test indisponible : ' . $e->getMessage());
        }

        // Garder la même connexion entre les requêtes pour pouvoir tout annuler.
        $this->client->disableReboot();
        $this->em->getConnection()->beginTransaction();

        $u = 'ZZT' . random_int(1000, 9999);
        $this->ref = [
            'b101' => (new Salle())->setNumero("$u-B101")->setCapacite(30)->setDisponible(true),
            'b102' => (new Salle())->setNumero("$u-B102")->setCapacite(10)->setDisponible(true),
            'hs' => (new Salle())->setNumero("$u-HS")->setCapacite(40)->setDisponible(false),
            'dupont' => (new Professeur())->setNom('Dupont')->setPrenom('Jean')->setMatricule("$u-P1"),
            'martin' => (new Professeur())->setNom('Martin')->setPrenom('Léa')->setMatricule("$u-P2"),
            'g1' => (new Groupe())->setNom("$u-G1")->setNiveau('L1')->setFiliere('Info'),
            'g2' => (new Groupe())->setNom("$u-G2")->setNiveau('L1')->setFiliere('Info'),
            'maths' => (new Matiere())->setNom('Mathématiques')->setCode($u)->setCoefficient(1),
            'admin' => (new User())->setEmail("$u@test.local")->setRoles(['ROLE_ADMIN'])->setPassword('x'),
        ];
        foreach ($this->ref as $o) {
            $this->em->persist($o);
        }

        // Séance existante : samedis 04 → 25/01/2031, 08:30-10:00, B101, Dupont, G1.
        $this->ref['existante'] = (new Seance())
            ->setMatiere($this->ref['maths'])->setSalle($this->ref['b101'])
            ->setProfesseur($this->ref['dupont'])->setGroupe($this->ref['g1'])
            ->setJourSemaine('Samedi')
            ->setHeureDebut(new \DateTimeImmutable('1970-01-01 08:30'))
            ->setHeureFin(new \DateTimeImmutable('1970-01-01 10:00'))
            ->setDateDebut(new \DateTimeImmutable('2031-01-04'))
            ->setDateFin(new \DateTimeImmutable('2031-01-25'));
        $this->em->persist($this->ref['existante']);
        $this->em->flush();

        $this->client->loginUser($this->ref['admin']);
    }

    protected function tearDown(): void
    {
        if (isset($this->em) && $this->em->getConnection()->isTransactionActive()) {
            $this->em->getConnection()->rollBack();
        }

        parent::tearDown();
    }

    public function testPanneauIndiqueSallesOccupeesHorsServiceEtCapacite(): void
    {
        $crawler = $this->client->request('GET', '/admin/seances/disponibilites', $this->params([
            'groupe' => $this->ref['g2']->getId(),
        ]));

        self::assertResponseIsSuccessful();

        $ligne = fn (Salle $s) => $crawler->filter(sprintf('tr[data-salle-id="%d"]', $s->getId()));

        self::assertSame('0', $ligne($this->ref['b101'])->attr('data-disponible'));
        self::assertStringContainsString('Occupée', $ligne($this->ref['b101'])->text());
        self::assertStringContainsString('Mathématiques', $ligne($this->ref['b101'])->text());
        self::assertStringContainsString('04/01/2031', $ligne($this->ref['b101'])->text());

        self::assertSame('1', $ligne($this->ref['b102'])->attr('data-disponible'));
        self::assertStringContainsString('10 places', $ligne($this->ref['b102'])->text());

        self::assertSame('0', $ligne($this->ref['hs'])->attr('data-disponible'));
        self::assertSame('1', $ligne($this->ref['hs'])->attr('data-hors-service'));
        self::assertStringContainsString('Hors service', $ligne($this->ref['hs'])->text());
    }

    public function testPanneauSignaleProfesseurEtGroupeOccupes(): void
    {
        $this->client->request('GET', '/admin/seances/disponibilites', $this->params([
            'salle' => $this->ref['b102']->getId(),
            'professeur' => $this->ref['dupont']->getId(),
            'groupe' => $this->ref['g1']->getId(),
        ]));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-danger', 'Le professeur Dupont Jean a déjà cours');
        self::assertAnySelectorTextContains('.alert-danger', 'a déjà cours');
    }

    public function testPanneauAvecSaisieIncompleteAfficheUneAide(): void
    {
        $this->client->request('GET', '/admin/seances/disponibilites', ['jourSemaine' => 'Samedi']);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('p', 'Renseignez le jour');
    }

    public function testPanneauHorairesInverses(): void
    {
        $this->client->request('GET', '/admin/seances/disponibilites', $this->params([
            'heureDebut' => '11:00',
            'heureFin' => '09:00',
        ]));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-warning', 'L’heure de début doit précéder');
    }

    public function testOccurrenceAnnuleeLibereLaSalleDansLePanneau(): void
    {
        $this->em->persist((new AnnulationSeance())
            ->setSeance($this->ref['existante'])
            ->setDateAnnulation(new \DateTimeImmutable('2031-01-11')));
        $this->em->flush();

        $crawler = $this->client->request('GET', '/admin/seances/disponibilites', $this->params([
            'dateDebut' => '2031-01-11',
            'dateFin' => '2031-01-11',
        ]));

        self::assertSame('1', $crawler->filter(sprintf('tr[data-salle-id="%d"]', $this->ref['b101']->getId()))->attr('data-disponible'));
    }

    public function testCreationEnConflitRenvoie422AvecMessagesSurLesChamps(): void
    {
        $crawler = $this->client->request('GET', '/admin/seances/new');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-controller="salle-disponibilite"]');

        $form = $crawler->selectButton('Enregistrer la séance')->form([
            'seance[matiere]' => $this->ref['maths']->getId(),
            'seance[professeur]' => $this->ref['dupont']->getId(),
            'seance[groupe]' => $this->ref['g2']->getId(),
            'seance[salle]' => $this->ref['b101']->getId(),
            'seance[jourSemaine]' => 'Samedi',
            'seance[heureDebut]' => '09:00',
            'seance[heureFin]' => '11:00',
            'seance[dateDebut]' => '2031-01-04',
            'seance[dateFin]' => '2031-01-25',
        ]);
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        $html = $this->client->getResponse()->getContent();
        self::assertStringContainsString('est déjà occupée le 04/01/2031', $html);
        self::assertStringContainsString('Le professeur Dupont Jean a déjà cours', $html);
        self::assertSame(1, $this->em->getRepository(Seance::class)->count(['salle' => $this->ref['b101']]));
    }

    public function testCreationDansSalleHorsServiceRefusee(): void
    {
        $crawler = $this->client->request('GET', '/admin/seances/new');
        $form = $crawler->selectButton('Enregistrer la séance')->form([
            'seance[matiere]' => $this->ref['maths']->getId(),
            'seance[professeur]' => $this->ref['martin']->getId(),
            'seance[groupe]' => $this->ref['g2']->getId(),
            'seance[salle]' => $this->ref['hs']->getId(),
            'seance[jourSemaine]' => 'Samedi',
            'seance[heureDebut]' => '14:00',
            'seance[heureFin]' => '15:00',
            'seance[dateDebut]' => '2031-01-04',
            'seance[dateFin]' => '2031-01-25',
        ]);
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('marquée indisponible (hors service)', $this->client->getResponse()->getContent());
    }

    public function testCreationSansConflitEstEnregistree(): void
    {
        $crawler = $this->client->request('GET', '/admin/seances/new');
        $form = $crawler->selectButton('Enregistrer la séance')->form([
            'seance[matiere]' => $this->ref['maths']->getId(),
            'seance[professeur]' => $this->ref['martin']->getId(),
            'seance[groupe]' => $this->ref['g2']->getId(),
            'seance[salle]' => $this->ref['b101']->getId(),
            'seance[jourSemaine]' => 'Samedi',
            'seance[heureDebut]' => '10:00',
            'seance[heureFin]' => '11:00',
            'seance[dateDebut]' => '2031-01-04',
            'seance[dateFin]' => '2031-01-25',
        ]);
        $this->client->submit($form);

        self::assertResponseRedirects('/admin/seances');
        self::assertSame(2, $this->em->getRepository(Seance::class)->count(['salle' => $this->ref['b101']]));
    }

    public function testModificationAfficheLePanneauEtNeSeBloquePasElleMeme(): void
    {
        $id = $this->ref['existante']->getId();
        $crawler = $this->client->request('GET', "/admin/seances/$id/edit");

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('tr[data-salle-id]');

        $this->client->submit($crawler->selectButton('Enregistrer les modifications')->form([
            'seance[heureFin]' => '10:30',
        ]));

        self::assertResponseRedirects('/admin/seances');
    }

    /** @return array<string, string|int> */
    private function params(array $surcharges = []): array
    {
        return $surcharges + [
            'jourSemaine' => 'Samedi',
            'heureDebut' => '09:00',
            'heureFin' => '10:00',
            'dateDebut' => '2031-01-04',
            'dateFin' => '2031-01-25',
        ];
    }
}
