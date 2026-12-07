<?php

namespace App\Controller;

use App\Entity\AnnulationSeance;
use App\Entity\Salle;
use App\Entity\Seance;
use App\Form\SeanceType;
use App\Repository\AnnulationSeanceRepository;
use App\Repository\GroupeRepository;
use App\Repository\ProfesseurRepository;
use App\Repository\SalleRepository;
use App\Repository\SeanceRepository;
use App\Service\CreneauSeance;
use App\Service\SalleDisponibiliteService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/seances')]
#[IsGranted('ROLE_ADMIN')]
class SeanceController extends AbstractController
{

    
#[Route('', name: 'app_seance_index', methods: ['GET'])]
public function index(
    SeanceRepository $seanceRepository,
    AnnulationSeanceRepository $annulationRepository
): Response {
    $seances = $seanceRepository->findAll();

    // Regrouper les annulations par identifiant de séance.
    $annulationsParSeance = [];

    foreach ($annulationRepository->findAll() as $annulation) {
        $seance = $annulation->getSeance();

        if ($seance !== null) {
            $annulationsParSeance[$seance->getId()][] = $annulation;
        }
    }

    return $this->render('seance/index.html.twig', [
        'seances' => $seances,
        'annulationsParSeance' => $annulationsParSeance,
    ]);
}


    #[Route('/new', name: 'app_seance_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        SalleDisponibiliteService $disponibilite
    ): Response {
        $seance = new Seance();

        $form = $this->createForm(SeanceType::class, $seance);
        $form->handleRequest($request);

        if (
            $form->isSubmitted() && $form->isValid()
            && $this->verifierSeance($form, $seance, $disponibilite, null)
        ) {
            $entityManager->persist($seance);
            $entityManager->flush();

            $this->addFlash('success', 'Séance programmée avec succès.');

            return $this->redirectToRoute('app_seance_index');
        }

        // Passer le FormInterface (et non sa vue) : Symfony renvoie alors
        // un HTTP 422 si le formulaire est invalide, ce dont Turbo a besoin
        // pour afficher les erreurs.
        return $this->render('seance/new.html.twig', [
            'form' => $form,
            'seance' => $seance,
            ...$this->panneauDisponibilites($form, $seance, $disponibilite),
        ]);
    }

    #[Route('/{id}/edit', name: 'app_seance_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function edit(
        Seance $seance,
        Request $request,
        EntityManagerInterface $entityManager,
        SalleDisponibiliteService $disponibilite
    ): Response {
        // Salle avant modification : une séance déjà placée dans une salle
        // passée « hors service » reste modifiable tant qu'on ne change pas de salle.
        $salleInitiale = $seance->getSalle();

        $form = $this->createForm(SeanceType::class, $seance);
        $form->handleRequest($request);

        if (
            $form->isSubmitted() && $form->isValid()
            && $this->verifierSeance($form, $seance, $disponibilite, $salleInitiale)
        ) {
            // La séance existe déjà : pas besoin de persist().
            $entityManager->flush();

            $this->addFlash('success', 'Séance modifiée avec succès.');

            return $this->redirectToRoute('app_seance_index');
        }

        return $this->render('seance/edit.html.twig', [
            'form' => $form,
            'seance' => $seance,
            ...$this->panneauDisponibilites($form, $seance, $disponibilite),
        ]);
    }

    /**
     * Fragment HTML « disponibilité des salles », rafraîchi en direct
     * par le contrôleur Stimulus salle-disponibilite pendant la saisie.
     */
    #[Route('/disponibilites', name: 'app_seance_disponibilites', methods: ['GET'])]
    public function disponibilites(
        Request $request,
        SalleDisponibiliteService $disponibilite,
        SalleRepository $salleRepository,
        ProfesseurRepository $professeurRepository,
        GroupeRepository $groupeRepository
    ): Response {
        $q = $request->query;

        $heure = static function (string $v): ?\DateTimeImmutable {
            $v = substr($v, 0, 5);
            $d = \DateTimeImmutable::createFromFormat('!H:i', $v);

            return $d && $d->format('H:i') === $v ? $d : null;
        };
        $date = static function (string $v): ?\DateTimeImmutable {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);

            return $d && $d->format('Y-m-d') === $v ? $d : null;
        };
        $id = static fn (string $nom): ?int => ctype_digit((string) $q->get($nom, '')) ? (int) $q->get($nom) : null;

        $heureDebut = $heure((string) $q->get('heureDebut', ''));
        $heureFin = $heure((string) $q->get('heureFin', ''));
        $dateDebut = $date((string) $q->get('dateDebut', ''));
        $dateFin = $date((string) $q->get('dateFin', ''));
        $jour = (string) $q->get('jourSemaine', '');

        $analyse = null;
        $erreur = null;

        // Saisie incomplète : le fragment affiche simplement un message d'aide.
        if ($jour !== '' && $heureDebut && $heureFin && $dateDebut && $dateFin) {
            $salle = $id('salle') !== null ? $salleRepository->find($id('salle')) : null;

            try {
                $creneau = new CreneauSeance(
                    $jour,
                    $heureDebut,
                    $heureFin,
                    $dateDebut,
                    $dateFin,
                    $salle,
                    $id('professeur') !== null ? $professeurRepository->find($id('professeur')) : null,
                    $id('groupe') !== null ? $groupeRepository->find($id('groupe')) : null,
                    $id('seance'),
                );
                $analyse = $disponibilite->analyser($creneau);
            } catch (\InvalidArgumentException $e) {
                $erreur = $e->getMessage();
            }
        }

        return $this->render('seance/_disponibilites.html.twig', [
            'analyse' => $analyse,
            'messages' => $analyse ? $disponibilite->messagesErreur($analyse['conflits']) : [],
            'erreurCreneau' => $erreur,
            'salleChoisieId' => $id('salle'),
        ]);
    }



#[Route('/{id}/annuler', name: 'app_seance_annuler', methods: ['GET', 'POST'])]
#[IsGranted('ROLE_ADMIN')]
public function annuler(
    Seance $seance,
    Request $request,
    AnnulationSeanceRepository $annulationRepository,
    EntityManagerInterface $em
): Response {
    if ($request->isMethod('POST')) {
        if (!$this->isCsrfTokenValid(
            'annuler_seance_' . $seance->getId(),
            (string) $request->request->get('_token', '')
        )) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $dateTexte = (string) $request->request->get('dateAnnulation', '');
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $dateTexte);

        if (!$date || $date->format('Y-m-d') !== $dateTexte) {
            $this->addFlash('danger', 'Date invalide.');
            return $this->redirectToRoute('app_seance_annuler', [
                'id' => $seance->getId(),
            ]);
        }

        $jours = [
            1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi',
            4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi',
            7 => 'Dimanche',
        ];

        if (
            $seance->getJourSemaine() !== $jours[(int) $date->format('N')]
            || $dateTexte < $seance->getDateDebut()->format('Y-m-d')
            || $dateTexte > $seance->getDateFin()->format('Y-m-d')
        ) {
            $this->addFlash('danger', 'La date ne correspond pas à cette séance.');
            return $this->redirectToRoute('app_seance_annuler', [
                'id' => $seance->getId(),
            ]);
        }

        $existante = $annulationRepository->findOneBy([
            'seance' => $seance,
            'dateAnnulation' => $date,
        ]);

        if ($existante) {
            $this->addFlash('warning', 'Cette occurrence est déjà annulée.');
            return $this->redirectToRoute('app_seance_index');
        }

        $annulation = new AnnulationSeance();
        $annulation->setSeance($seance);
        $annulation->setDateAnnulation($date);

        $motif = trim((string) $request->request->get('motif', ''));
        $annulation->setMotif($motif !== '' ? $motif : null);

        $em->persist($annulation);
        $em->flush();

        $this->addFlash('success', 'Occurrence annulée sans supprimer la séance.');

        return $this->redirectToRoute('app_seance_index');
    }

    return $this->render('seance/annuler.html.twig', [
        'seance' => $seance,
    ]);
}


#[Route(
    '/annulations/{id}/reactiver',
    name: 'app_seance_reactiver',
    methods: ['POST']
)]
#[IsGranted('ROLE_ADMIN')]
public function reactiver(
    AnnulationSeance $annulation,
    Request $request,
    EntityManagerInterface $em
): Response {
    $token = (string) $request->request->get('_token', '');

    if (!$this->isCsrfTokenValid(
        'reactiver_annulation_' . $annulation->getId(),
        $token
    )) {
        throw $this->createAccessDeniedException(
            'Jeton CSRF invalide.'
        );
    }

    $date = $annulation->getDateAnnulation();

    // On supprime uniquement l'annulation.
    // La séance récurrente reste enregistrée.
    $em->remove($annulation);
    $em->flush();

    $this->addFlash(
        'success',
        'La séance du ' . $date->format('d/m/Y') .
        ' a été réactivée.'
    );

    return $this->redirectToRoute('app_seance_index');
}

    /**
     * Contrôles métier après la validation du formulaire.
     * Ajoute les erreurs sur les champs concernés ; renvoie true si tout est valide.
     */
    private function verifierSeance(
        FormInterface $form,
        Seance $seance,
        SalleDisponibiliteService $disponibilite,
        ?Salle $salleInitiale
    ): bool {
        if ($seance->getHeureFin()->format('H:i:s') <= $seance->getHeureDebut()->format('H:i:s')) {
            $form->get('heureFin')->addError(new FormError(
                'L’heure de fin doit être après l’heure de début.'
            ));
        }

        if ($seance->getDateFin()->format('Y-m-d') < $seance->getDateDebut()->format('Y-m-d')) {
            $form->get('dateFin')->addError(new FormError(
                'La date de fin doit être après ou égale à la date de début.'
            ));
        }

        if (!$form->isValid()) {
            return false;
        }

        $salle = $seance->getSalle();

        if ($salle->isDisponible() === false && $salle !== $salleInitiale) {
            $form->get('salle')->addError(new FormError(sprintf(
                'La salle %s est marquée indisponible (hors service).',
                $salle->getNumero()
            )));
        }

        $conflits = $disponibilite->trouverConflits(CreneauSeance::fromSeance($seance));

        foreach ($disponibilite->messagesErreur($conflits) as $champ => $messages) {
            foreach ($messages as $message) {
                $form->get($champ)->addError(new FormError($message));
            }
        }

        return $form->isValid();
    }

    /**
     * Données du panneau de disponibilité pour le premier affichage
     * (modification, ou formulaire renvoyé avec erreurs).
     *
     * @return array{analyse: ?array, messages: array, erreurCreneau: ?string, salleChoisieId: ?int}
     */
    private function panneauDisponibilites(
        FormInterface $form,
        Seance $seance,
        SalleDisponibiliteService $disponibilite
    ): array {
        $vide = ['analyse' => null, 'messages' => [], 'erreurCreneau' => null, 'salleChoisieId' => $seance->getSalle()?->getId()];

        if (
            !$seance->getJourSemaine() || !$seance->getHeureDebut() || !$seance->getHeureFin()
            || !$seance->getDateDebut() || !$seance->getDateFin()
        ) {
            return $vide;
        }

        try {
            $analyse = $disponibilite->analyser(CreneauSeance::fromSeance($seance));
        } catch (\InvalidArgumentException $e) {
            return ['erreurCreneau' => $e->getMessage()] + $vide;
        }

        // Les messages de conflit sont déjà affichés sur les champs après envoi.
        return [
            'analyse' => $analyse,
            'messages' => $form->isSubmitted() ? [] : $disponibilite->messagesErreur($analyse['conflits']),
        ] + $vide;
    }
}
