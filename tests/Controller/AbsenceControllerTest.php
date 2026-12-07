<?php

namespace App\Tests\Controller;

use App\Entity\Absence;
use App\Entity\AnnulationSeance;
use App\Entity\Etudiant;
use App\Entity\Groupe;
use App\Entity\Matiere;
use App\Entity\Professeur;
use App\Entity\Salle;
use App\Entity\Seance;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Module absences : administrateur, professeur (appel) et étudiant.
 * Base de test, chaque test est annulé (transaction).
 *
 * Séance « algo » : lundis 08:30-10:00 du 07/09/2026 au 31/12/2031, groupe G1, prof Durand.
 * Lundis passés utilisés : 16/11, 23/11, 30/11/2026. Lundi futur : 06/01/2031.
 */
final class AbsenceControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    /** @var array<string, object> */
    private array $r = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        try {
            $this->em->getConnection()->executeQuery('SELECT etudiant_id FROM absence LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Base de test indisponible ou schéma non à jour : ' . $e->getMessage());
        }

        $this->client->disableReboot();
        $this->em->getConnection()->beginTransaction();

        $u = 'ZZT' . random_int(1000, 9999);
        $this->r = [
            'salle' => (new Salle())->setNumero("$u-S")->setCapacite(30)->setDisponible(true),
            'g1' => (new Groupe())->setNom("$u-G1")->setNiveau('L2')->setFiliere('Info'),
            'g2' => (new Groupe())->setNom("$u-G2")->setNiveau('L2')->setFiliere('Info'),
            'algo' => (new Matiere())->setNom("Algo $u")->setCode("$u-A")->setCoefficient(2),
            'bdd' => (new Matiere())->setNom("BDD $u")->setCode("$u-B")->setCoefficient(1),
            'uAdmin' => (new User())->setEmail("$u-admin@t.local")->setRoles(['ROLE_ADMIN'])->setPassword('x'),
            'uProf' => (new User())->setEmail("$u-prof@t.local")->setRoles(['ROLE_PROFESSOR'])->setPassword('x'),
            'uProf2' => (new User())->setEmail("$u-prof2@t.local")->setRoles(['ROLE_PROFESSOR'])->setPassword('x'),
            'uSami' => (new User())->setEmail("$u-sami@t.local")->setRoles(['ROLE_STUDENT'])->setPassword('x'),
            'uLina' => (new User())->setEmail("$u-lina@t.local")->setRoles(['ROLE_STUDENT'])->setPassword('x'),
        ];
        $this->r['durand'] = (new Professeur())->setNom('Durand')->setPrenom('Alice')->setMatricule("$u-P1")->setUser($this->r['uProf']);
        $this->r['petit'] = (new Professeur())->setNom('Petit')->setPrenom('Marc')->setMatricule("$u-P2")->setUser($this->r['uProf2']);
        $this->r['sami'] = (new Etudiant())->setNom('Martin')->setPrenom('Sami')->setMatricule("$u-E1")->setGroupe($this->r['g1'])->setUser($this->r['uSami']);
        $this->r['lina'] = (new Etudiant())->setNom('Benali')->setPrenom('Lina')->setMatricule("$u-E2")->setGroupe($this->r['g1'])->setUser($this->r['uLina']);
        $this->r['omar'] = (new Etudiant())->setNom('Zaid')->setPrenom('Omar')->setMatricule("$u-E3")->setGroupe($this->r['g2']);

        foreach ($this->r as $o) {
            $this->em->persist($o);
        }

        $this->r['sAlgo'] = $this->seance('algo', 'durand', 'g1', 'Lundi');
        $this->r['sBdd'] = $this->seance('bdd', 'petit', 'g2', 'Mardi');

        // Occurrence annulée : lundi 23/11/2026.
        $this->em->persist((new AnnulationSeance())->setSeance($this->r['sAlgo'])->setDateAnnulation(new \DateTimeImmutable('2026-11-23')));
        $this->em->flush();
    }

    protected function tearDown(): void
    {
        if (isset($this->em) && $this->em->getConnection()->isTransactionActive()) {
            $this->em->getConnection()->rollBack();
        }

        parent::tearDown();
    }

    // ------------------------------------------------------------------ administrateur

    public function testAdminAjouteUneAbsence(): void
    {
        $this->client->loginUser($this->r['uAdmin']);
        $this->soumettreFormulaireAdmin('sami', 'sAlgo', '2026-11-30', true);

        self::assertResponseRedirects('/absence/');
        $absence = $this->em->getRepository(Absence::class)->findOneBy(['etudiant' => $this->r['sami']]);
        self::assertNotNull($absence);
        self::assertTrue($absence->isJustifiee());
        self::assertSame('2026-11-30', $absence->getDateAbsence()->format('Y-m-d'));
    }

    #[DataProvider('casInvalides')]
    public function testAdminRefuseLesAbsencesInvalides(string $etudiant, string $date, string $message): void
    {
        $this->client->loginUser($this->r['uAdmin']);
        $this->soumettreFormulaireAdmin($etudiant, 'sAlgo', $date);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString($message, html_entity_decode($this->client->getResponse()->getContent(), ENT_QUOTES));
        self::assertSame(0, $this->em->getRepository(Absence::class)->count(['seance' => $this->r['sAlgo']]));
    }

    public static function casInvalides(): iterable
    {
        yield 'mauvais jour' => ['sami', '2026-12-01', 'Cette séance a lieu le lundi'];
        yield 'avant la période' => ['sami', '2026-08-31', 'en dehors de la période'];
        yield 'séance future' => ['sami', '2031-01-06', 'pas encore eu lieu'];
        yield 'occurrence annulée' => ['sami', '2026-11-23', 'a été annulée'];
        yield 'étudiant d’un autre groupe' => ['omar', '2026-11-30', "n'appartient pas au groupe"];
    }

    public function testAdminNePeutPasCreerDeDoublon(): void
    {
        $this->absence('sami', 'sAlgo', '2026-11-30');
        $this->client->loginUser($this->r['uAdmin']);
        $this->soumettreFormulaireAdmin('sami', 'sAlgo', '2026-11-30');

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('déjà enregistrée', $this->client->getResponse()->getContent());
        self::assertSame(1, $this->em->getRepository(Absence::class)->count(['etudiant' => $this->r['sami']]));
    }

    public function testAdminModifieLaJustification(): void
    {
        $absence = $this->absence('sami', 'sAlgo', '2026-11-30');
        $this->client->loginUser($this->r['uAdmin']);

        $crawler = $this->client->request('GET', '/absence/' . $absence->getId() . '/edit');
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Enregistrer les modifications')->form();
        $form['absence[justifiee]']->tick();
        $this->client->submit($form);

        self::assertResponseRedirects('/absence/');
        // L'EntityManager est réinitialisé entre les requêtes : on relit en base.
        $this->em->clear();
        self::assertTrue($this->em->getRepository(Absence::class)->find($absence->getId())->isJustifiee());
    }

    public function testAdminSupprimeAvecJetonEtConfirmation(): void
    {
        $absence = $this->absence('sami', 'sAlgo', '2026-11-30');
        $id = $absence->getId();
        $this->client->loginUser($this->r['uAdmin']);

        $crawler = $this->client->request('GET', '/absence/' . $id);
        $formulaire = $crawler->filter(sprintf('form[action="/absence/%d"]', $id));
        self::assertStringContainsString('confirm(', $formulaire->attr('onsubmit'));

        // Jeton invalide : rien n'est supprimé.
        $this->client->request('POST', '/absence/' . $id, ['_token' => 'faux']);
        self::assertSame(1, $this->em->getRepository(Absence::class)->count(['id' => $id]));

        $this->client->submit($formulaire->form());
        self::assertResponseRedirects('/absence/');
        $this->em->clear();
        self::assertNull($this->em->getRepository(Absence::class)->find($id));
    }

    public function testAdminFiltreEtStatistiques(): void
    {
        $this->absence('sami', 'sAlgo', '2026-11-30');
        $this->absence('lina', 'sAlgo', '2026-11-30', true);
        $this->absence('sami', 'sAlgo', '2026-11-16');
        $this->absence('omar', 'sBdd', '2026-11-24');
        $this->client->loginUser($this->r['uAdmin']);

        $crawler = $this->client->request('GET', '/absence/', ['groupe' => $this->r['g1']->getId(), 'du' => '2026-11-20']);
        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('tbody tr'));
        self::assertStringNotContainsString('ZAID', $crawler->filter('tbody')->text());

        $crawler = $this->client->request('GET', '/absence/', ['matiere' => $this->r['bdd']->getId()]);
        self::assertCount(1, $crawler->filter('tbody tr'));

        $crawler = $this->client->request('GET', '/absence/', ['etudiant' => $this->r['sami']->getId(), 'justifiee' => '0']);
        self::assertCount(2, $crawler->filter('tbody tr'));

        $crawler = $this->client->request('GET', '/absence/statistiques', ['groupe' => $this->r['g1']->getId()]);
        self::assertResponseIsSuccessful();
        $texte = $crawler->filter('body')->text();
        self::assertStringContainsString('Sami Martin', $texte);
        self::assertStringContainsString('Étudiants les plus absents', $texte);
        self::assertSame('3', trim($crawler->filter('.card .fs-3')->first()->text()));
    }

    // ------------------------------------------------------------------ professeur

    public function testProfesseurFaitLAppelSansDoublonEtConserveLesJustifiees(): void
    {
        $this->absence('lina', 'sAlgo', '2026-11-30', true); // justifiée par l'administration
        $this->client->loginUser($this->r['uProf']);
        $url = sprintf('/professor/seances/%d/appel/2026-11-30', $this->r['sAlgo']->getId());

        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('input[type=checkbox][name="absents[]"]'));
        self::assertCount(1, $crawler->filter('input[type=checkbox][disabled]'), 'absence justifiée verrouillée');

        self::assertCount(1, $crawler->filter(sprintf('input[type=checkbox][value="%d"][disabled]', $this->r['lina']->getId())));
        $jeton = $crawler->filter('input[name=_token]')->attr('value');

        // Sami coché absent (Lina reste absente justifiée).
        $this->client->request('POST', $url, ['_token' => $jeton, 'absents' => [$this->r['sami']->getId()]]);
        self::assertResponseRedirects($url);
        self::assertSame(2, $this->compter('sAlgo', '2026-11-30'));

        // La page rechargée renvoie l'état actuel ; le renvoyer tel quel ne crée aucun doublon.
        $crawler = $this->client->request('GET', $url);
        self::assertCount(1, $crawler->filter(sprintf('input[type=checkbox][value="%d"][checked]:not([disabled])', $this->r['sami']->getId())));
        $this->client->submit($crawler->selectButton("Enregistrer l'appel")->form());
        self::assertResponseRedirects($url);
        self::assertSame(2, $this->compter('sAlgo', '2026-11-30'));

        // Plus aucun absent coché : Sami retiré, Lina (justifiée) conservée.
        $this->client->request('POST', $url, ['_token' => $jeton]);
        self::assertSame(1, $this->compter('sAlgo', '2026-11-30'));
        $this->em->clear();
        $restante = $this->em->getRepository(Absence::class)->findOneBy(['seance' => $this->r['sAlgo']->getId()]);
        self::assertSame($this->r['lina']->getId(), $restante->getEtudiant()->getId());
        self::assertTrue($restante->isJustifiee());
    }

    public function testProfesseurNeMarquePasUnEtudiantHorsGroupe(): void
    {
        $this->client->loginUser($this->r['uProf']);
        $url = sprintf('/professor/seances/%d/appel/2026-11-30', $this->r['sAlgo']->getId());
        $crawler = $this->client->request('GET', $url);

        $this->client->request('POST', $url, [
            '_token' => $crawler->filter('input[name=_token]')->attr('value'),
            'absents' => [$this->r['omar']->getId()],
        ]);

        self::assertSame(0, $this->compter('sAlgo', '2026-11-30'));
    }

    public function testProfesseurNePeutPasFaireLAppelDUnAutreProfesseur(): void
    {
        $this->client->loginUser($this->r['uProf2']);
        $this->client->request('GET', sprintf('/professor/seances/%d/appel/2026-11-30', $this->r['sAlgo']->getId()));

        self::assertResponseStatusCodeSame(403);
    }

    public function testAppelRefuseSurOccurrenceFutureOuAnnulee(): void
    {
        $this->client->loginUser($this->r['uProf']);

        $crawler = $this->client->request('GET', sprintf('/professor/seances/%d/appel/2031-01-06', $this->r['sAlgo']->getId()));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-warning', 'pas encore eu lieu');
        self::assertCount(0, $crawler->filter('input[type=checkbox]'));

        $this->client->request('POST', sprintf('/professor/seances/%d/appel/2026-11-23', $this->r['sAlgo']->getId()), [
            'absents' => [$this->r['sami']->getId()],
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.alert-warning', 'a été annulée');
        self::assertSame(0, $this->compter('sAlgo', '2026-11-23'));
    }

    public function testHistoriqueDuProfesseurLimiteASesSeances(): void
    {
        $this->absence('sami', 'sAlgo', '2026-11-30');
        $this->absence('omar', 'sBdd', '2026-11-24');
        $this->client->loginUser($this->r['uProf']);

        $crawler = $this->client->request('GET', '/professor/absences');
        self::assertResponseIsSuccessful();
        $historique = $crawler->filter('table.table')->last()->text();
        self::assertStringContainsString('MARTIN', $historique);
        self::assertStringNotContainsString('ZAID', $historique);
    }

    // ------------------------------------------------------------------ étudiant

    public function testEtudiantVoitUniquementSesAbsences(): void
    {
        $this->absence('sami', 'sAlgo', '2026-11-30');
        $this->absence('sami', 'sAlgo', '2026-11-16', true);
        $this->absence('lina', 'sAlgo', '2026-11-30');
        $this->client->loginUser($this->r['uSami']);

        $crawler = $this->client->request('GET', '/student/absences');
        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('tbody tr'));
        self::assertSame('2', trim($crawler->filter('.card .fs-3')->first()->text()));
        $texte = $crawler->filter('tbody')->text();
        self::assertStringContainsString('30/11/2026', $texte);
        self::assertStringContainsString($this->r['algo']->getNom(), $texte);
        self::assertStringContainsString('Alice Durand', $texte);
        self::assertSelectorNotExists('form[method=post]');
    }

    public function testEtudiantNePeutRienModifier(): void
    {
        $absence = $this->absence('sami', 'sAlgo', '2026-11-30');
        $this->client->loginUser($this->r['uSami']);

        foreach ([
            ['GET', '/absence/'],
            ['GET', '/absence/new'],
            ['GET', '/absence/' . $absence->getId() . '/edit'],
            ['POST', '/absence/' . $absence->getId()],
            ['GET', sprintf('/professor/seances/%d/appel/2026-11-30', $this->r['sAlgo']->getId())],
        ] as [$methode, $url]) {
            $this->client->request($methode, $url);
            self::assertResponseStatusCodeSame(403, "$methode $url");
        }

        self::assertSame(1, $this->compter('sAlgo', '2026-11-30'));
    }

    // ------------------------------------------------------------------ outils

    private function soumettreFormulaireAdmin(string $etudiant, string $seance, string $date, bool $justifiee = false): void
    {
        $crawler = $this->client->request('GET', '/absence/new');
        $form = $crawler->selectButton('Enregistrer')->form([
            'absence[etudiant]' => $this->r[$etudiant]->getId(),
            'absence[seance]' => $this->r[$seance]->getId(),
            'absence[dateAbsence]' => $date,
        ]);
        if ($justifiee) {
            $form['absence[justifiee]']->tick();
        }
        $this->client->submit($form);
    }

    private function seance(string $matiere, string $prof, string $groupe, string $jour): Seance
    {
        $seance = (new Seance())
            ->setMatiere($this->r[$matiere])->setProfesseur($this->r[$prof])
            ->setGroupe($this->r[$groupe])->setSalle($this->r['salle'])
            ->setJourSemaine($jour)
            ->setHeureDebut(new \DateTimeImmutable('1970-01-01 08:30'))
            ->setHeureFin(new \DateTimeImmutable('1970-01-01 10:00'))
            ->setDateDebut(new \DateTimeImmutable('2026-09-07'))
            ->setDateFin(new \DateTimeImmutable('2031-12-31'));
        $this->em->persist($seance);

        return $seance;
    }

    private function absence(string $etudiant, string $seance, string $date, bool $justifiee = false): Absence
    {
        $absence = (new Absence())
            ->setEtudiant($this->r[$etudiant])
            ->setSeance($this->r[$seance])
            ->setDateAbsence(new \DateTimeImmutable($date))
            ->setJustifiee($justifiee);
        $this->em->persist($absence);
        $this->em->flush();

        return $absence;
    }

    private function compter(string $seance, string $date): int
    {
        return $this->em->getRepository(Absence::class)->count([
            'seance' => $this->r[$seance],
            'dateAbsence' => new \DateTimeImmutable($date),
        ]);
    }
}
