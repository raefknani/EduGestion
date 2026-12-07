<?php

namespace App\Tests\Controller;

use App\Entity\Etudiant;
use App\Entity\Groupe;
use App\Entity\Matiere;
use App\Entity\Note;
use App\Entity\Professeur;
use App\Entity\Salle;
use App\Entity\Seance;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class NoteControllerTest extends WebTestCase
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
            $this->em->getConnection()->executeQuery(
                'SELECT etudiant_id, matiere_id, groupe_id, professeur_id, evaluation, type_evaluation, date_evaluation FROM note LIMIT 0'
            );
        } catch (\Throwable $e) {
            self::markTestSkipped('Base de test indisponible ou migration des notes non appliquée : ' . $e->getMessage());
        }

        $this->client->disableReboot();
        $this->em->getConnection()->beginTransaction();
        $suffixe = 'NT' . random_int(1000, 9999);

        $this->r = [
            'g1' => (new Groupe())->setNom("$suffixe-G1")->setNiveau('L2')->setFiliere('Informatique'),
            'g2' => (new Groupe())->setNom("$suffixe-G2")->setNiveau('L2')->setFiliere('Informatique'),
            'm1' => (new Matiere())->setNom("$suffixe-Algorithmique")->setCode("$suffixe-A")->setCoefficient(2),
            'm2' => (new Matiere())->setNom("$suffixe-Base de données")->setCode("$suffixe-B")->setCoefficient(1),
            'salle' => (new Salle())->setNumero("$suffixe-S")->setCapacite(30)->setDisponible(true),
            'uAdmin' => (new User())->setEmail("$suffixe-admin@test.local")->setRoles(['ROLE_ADMIN'])->setPassword('x'),
            'uProf1' => (new User())->setEmail("$suffixe-prof1@test.local")->setRoles(['ROLE_PROFESSOR'])->setPassword('x'),
            'uProf2' => (new User())->setEmail("$suffixe-prof2@test.local")->setRoles(['ROLE_PROFESSOR'])->setPassword('x'),
            'uStudent1' => (new User())->setEmail("$suffixe-student1@test.local")->setRoles(['ROLE_STUDENT'])->setPassword('x'),
            'uStudent2' => (new User())->setEmail("$suffixe-student2@test.local")->setRoles(['ROLE_STUDENT'])->setPassword('x'),
            'uStudent3' => (new User())->setEmail("$suffixe-student3@test.local")->setRoles(['ROLE_STUDENT'])->setPassword('x'),
        ];
        $this->r['p1'] = (new Professeur())->setNom('Durand')->setPrenom('Alice')->setMatricule("$suffixe-P1")->setUser($this->r['uProf1']);
        $this->r['p2'] = (new Professeur())->setNom('Petit')->setPrenom('Marc')->setMatricule("$suffixe-P2")->setUser($this->r['uProf2']);
        $this->r['e1'] = (new Etudiant())->setNom('Martin')->setPrenom('Sami')->setMatricule("$suffixe-E1")->setGroupe($this->r['g1'])->setUser($this->r['uStudent1']);
        $this->r['e2'] = (new Etudiant())->setNom('Benali')->setPrenom('Lina')->setMatricule("$suffixe-E2")->setGroupe($this->r['g1'])->setUser($this->r['uStudent2']);
        $this->r['e3'] = (new Etudiant())->setNom('Zaid')->setPrenom('Omar')->setMatricule("$suffixe-E3")->setGroupe($this->r['g2'])->setUser($this->r['uStudent3']);
        $this->r['e4'] = (new Etudiant())->setNom('Sans')->setPrenom('Groupe')->setMatricule("$suffixe-E4");

        foreach ($this->r as $entity) {
            $this->em->persist($entity);
        }

        $this->seance('p1', 'm1', 'g1');
        $this->seance('p2', 'm2', 'g2');
        $this->em->flush();
    }

    protected function tearDown(): void
    {
        if (isset($this->em) && $this->em->getConnection()->isTransactionActive()) {
            $this->em->getConnection()->rollBack();
        }

        parent::tearDown();
    }

    public function testProfesseurNePeutNoterQueSonGroupeEtSaMatiere(): void
    {
        $this->client->loginUser($this->r['uProf1']);
        $url = '/professor/notes/new';
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter(\sprintf(
            'select[name="note[etudiant]"] option[value="%d"]',
            $this->r['e3']->getId()
        )));

        $this->client->request('POST', $url, [
            'note' => [
                '_token' => $crawler->filter('input[name="note[_token]"]')->attr('value'),
                'etudiant' => $this->r['e3']->getId(),
                'matiere' => $this->r['m2']->getId(),
                'evaluation' => 'Contrôle interdit',
                'typeEvaluation' => 'controle',
                'dateEvaluation' => '2026-11-30',
                'note' => '15',
            ],
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->em->getRepository(Note::class)->count([]));
    }

    public function testProfesseurPeutSaisirUneNoteSurSonAffectation(): void
    {
        $this->client->loginUser($this->r['uProf1']);
        $crawler = $this->client->request('GET', '/professor/notes/new');

        $this->client->submit($crawler->selectButton('Enregistrer')->form([
            'note[etudiant]' => $this->r['e1']->getId(),
            'note[matiere]' => $this->r['m1']->getId(),
            'note[evaluation]' => 'Examen semestriel',
            'note[typeEvaluation]' => 'examen',
            'note[dateEvaluation]' => '2026-11-30',
            'note[note]' => '15.5',
        ]));

        self::assertResponseRedirects('/professor/notes');
        $note = $this->em->getRepository(Note::class)->findOneBy(['etudiant' => $this->r['e1']]);
        self::assertNotNull($note);
        self::assertSame($this->r['g1']->getId(), $note->getGroupe()->getId());
        self::assertSame($this->r['p1']->getId(), $note->getProfesseur()->getId());
    }

    public function testAdministrationRefuseUnEtudiantSansGroupe(): void
    {
        $this->client->loginUser($this->r['uAdmin']);
        $crawler = $this->client->request('GET', '/note/new');

        $this->client->submit($crawler->selectButton('Enregistrer')->form([
            'note[etudiant]' => $this->r['e4']->getId(),
            'note[matiere]' => $this->r['m1']->getId(),
            'note[professeur]' => $this->r['p1']->getId(),
            'note[evaluation]' => 'Évaluation sans groupe',
            'note[typeEvaluation]' => 'devoir',
            'note[dateEvaluation]' => '2026-11-30',
            'note[note]' => '15',
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('doit appartenir à un groupe', (string) $this->client->getResponse()->getContent());
        self::assertSame(0, $this->em->getRepository(Note::class)->count([]));
    }

    public function testAdminPeutConsulterEtRattacherUneNoteHistorique(): void
    {
        $this->em->getConnection()->insert('note', [
            'nom_etudiant' => 'Ancien nom inconnu',
            'matiere' => 'Ancienne matière inconnue',
            'evaluation' => 'Évaluation historique #test',
            'note' => 8.5,
        ]);
        $noteId = (int) $this->em->getConnection()->lastInsertId();
        $this->client->loginUser($this->r['uAdmin']);

        $crawler = $this->client->request('GET', '/note/');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Ancien nom inconnu', $crawler->filter('tbody')->text());
        self::assertStringContainsString('Ancienne matière inconnue', $crawler->filter('tbody')->text());
        self::assertStringContainsString('À rattacher', $crawler->filter('tbody')->text());

        $crawler = $this->client->request('GET', \sprintf('/note/%d/edit', $noteId));
        $this->client->submit($crawler->selectButton('Enregistrer les modifications')->form([
            'note[etudiant]' => $this->r['e1']->getId(),
            'note[matiere]' => $this->r['m1']->getId(),
            'note[professeur]' => $this->r['p1']->getId(),
            'note[evaluation]' => 'Évaluation historique #test',
            'note[typeEvaluation]' => 'examen',
            'note[dateEvaluation]' => '2026-11-30',
            'note[note]' => '8.5',
        ]));

        self::assertResponseRedirects('/note/');
        $this->em->clear();
        $noteRattachee = $this->em->getRepository(Note::class)->find($noteId);
        self::assertSame($this->r['e1']->getId(), $noteRattachee->getEtudiant()->getId());
        self::assertNull($noteRattachee->getLegacyNomEtudiant());
    }

    public function testProfesseurNePeutModifierQueSesPropresNotes(): void
    {
        $autreNote = $this->note('e3', 'p2', 'm2', 'Devoir', 'devoir', '2026-11-30', 14);
        $this->client->loginUser($this->r['uProf1']);

        $this->client->request('GET', \sprintf('/professor/notes/%d/edit', $autreNote->getId()));
        self::assertResponseStatusCodeSame(403);

        $saNote = $this->note('e1', 'p1', 'm1', 'Contrôle', 'controle', '2026-11-29', 10);
        $crawler = $this->client->request('GET', \sprintf('/professor/notes/%d/edit', $saNote->getId()));
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Enregistrer les modifications')->form([
            'note[note]' => '17',
        ]));

        self::assertResponseRedirects('/professor/notes');
        $this->em->clear();
        self::assertSame(17.0, $this->em->getRepository(Note::class)->find($saNote->getId())->getNote());
    }

    public function testAdminFiltreParGroupeEtLesNotesRefusentLesDoublonsEtLesValeursHorsBornes(): void
    {
        $this->note('e1', 'p1', 'm1', 'Examen final', 'examen', '2026-11-30', 14);
        $this->note('e3', 'p2', 'm2', 'Devoir 1', 'devoir', '2026-11-29', 16);
        $this->client->loginUser($this->r['uAdmin']);

        $crawler = $this->client->request('GET', '/note/', ['groupe' => $this->r['g2']->getId()]);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('tbody tr'));
        self::assertStringContainsString('Devoir 1', $crawler->filter('tbody')->text());

        $crawler = $this->client->request('GET', '/note/', [
            'matiere' => $this->r['m1']->getId(),
            'professeur' => $this->r['p1']->getId(),
        ]);
        self::assertCount(1, $crawler->filter('tbody tr'));
        self::assertStringContainsString('Examen final', $crawler->filter('tbody')->text());

        $crawler = $this->client->request('GET', '/note/new');
        $this->client->submit($crawler->selectButton('Enregistrer')->form([
            'note[etudiant]' => $this->r['e1']->getId(),
            'note[matiere]' => $this->r['m1']->getId(),
            'note[professeur]' => $this->r['p1']->getId(),
            'note[evaluation]' => 'Examen final',
            'note[typeEvaluation]' => 'examen',
            'note[dateEvaluation]' => '2026-11-30',
            'note[note]' => '21',
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSame(2, $this->em->getRepository(Note::class)->count([]));

        $crawler = $this->client->request('GET', '/note/new');
        $this->client->submit($crawler->selectButton('Enregistrer')->form([
            'note[etudiant]' => $this->r['e1']->getId(),
            'note[matiere]' => $this->r['m1']->getId(),
            'note[professeur]' => $this->r['p1']->getId(),
            'note[evaluation]' => 'Examen final',
            'note[typeEvaluation]' => 'examen',
            'note[dateEvaluation]' => '2026-11-30',
            'note[note]' => '13',
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSame(2, $this->em->getRepository(Note::class)->count([]));
    }

    public function testEtudiantVoitSesNotesEtSaMoyenneParMatiere(): void
    {
        $this->note('e1', 'p1', 'm1', 'Devoir 1', 'devoir', '2026-11-01', 12);
        $this->note('e1', 'p1', 'm1', 'Devoir 2', 'devoir', '2026-11-15', 16);
        $this->note('e2', 'p1', 'm1', 'Devoir 3', 'devoir', '2026-11-22', 20);
        $this->client->loginUser($this->r['uStudent1']);

        $crawler = $this->client->request('GET', '/student/notes');

        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('tbody tr'));
        self::assertStringContainsString('14,00', $crawler->filter('.card .fs-3')->first()->text());
        self::assertStringNotContainsString('Devoir 3', $crawler->filter('tbody')->text());
    }

    private function seance(string $professeur, string $matiere, string $groupe): Seance
    {
        $seance = (new Seance())
            ->setProfesseur($this->r[$professeur])
            ->setMatiere($this->r[$matiere])
            ->setGroupe($this->r[$groupe])
            ->setSalle($this->r['salle'])
            ->setJourSemaine('Lundi')
            ->setHeureDebut(new \DateTimeImmutable('1970-01-01 08:30'))
            ->setHeureFin(new \DateTimeImmutable('1970-01-01 10:00'))
            ->setDateDebut(new \DateTimeImmutable('2026-09-01'))
            ->setDateFin(new \DateTimeImmutable('2031-12-31'));
        $this->em->persist($seance);

        return $seance;
    }

    private function note(
        string $etudiant,
        string $professeur,
        string $matiere,
        string $evaluation,
        string $type,
        string $date,
        float $valeur
    ): Note {
        $note = (new Note())
            ->setEtudiant($this->r[$etudiant])
            ->setGroupe($this->r[$etudiant]->getGroupe())
            ->setProfesseur($this->r[$professeur])
            ->setMatiere($this->r[$matiere])
            ->setEvaluation($evaluation)
            ->setTypeEvaluation($type)
            ->setDateEvaluation(new \DateTimeImmutable($date))
            ->setNote($valeur);
        $this->em->persist($note);
        $this->em->flush();

        return $note;
    }
}
