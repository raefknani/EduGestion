<?php

namespace App\Form;

use App\Entity\Absence;
use App\Entity\Etudiant;
use App\Entity\Seance;
use App\Repository\EtudiantRepository;
use App\Repository\SeanceRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class AbsenceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('etudiant', EntityType::class, [
                'class' => Etudiant::class,
                'label' => 'Étudiant',
                'placeholder' => 'Choisir un étudiant',
                'query_builder' => static fn (EtudiantRepository $r) => $r->createQueryBuilder('e')
                    ->leftJoin('e.groupe', 'g')->addSelect('g')
                    ->orderBy('e.nom', 'ASC')->addOrderBy('e.prenom', 'ASC'),
                'choice_label' => static fn (Etudiant $e): string => sprintf(
                    '%s %s — %s (%s)',
                    mb_strtoupper((string) $e->getNom()),
                    $e->getPrenom(),
                    $e->getMatricule(),
                    $e->getGroupe()?->getNom() ?? 'sans groupe'
                ),
                'attr' => ['class' => 'form-select'],
            ])
            ->add('seance', EntityType::class, [
                'class' => Seance::class,
                'label' => 'Séance',
                'placeholder' => 'Choisir une séance',
                'query_builder' => static fn (SeanceRepository $r) => $r->createQueryBuilder('s')
                    ->join('s.matiere', 'm')->addSelect('m')
                    ->join('s.groupe', 'g')->addSelect('g')
                    ->join('s.professeur', 'p')->addSelect('p')
                    ->orderBy('g.nom', 'ASC')->addOrderBy('m.nom', 'ASC'),
                'group_by' => static fn (Seance $s): string => 'Groupe ' . $s->getGroupe()?->getNom(),
                'choice_label' => static fn (Seance $s): string => sprintf(
                    '%s — %s %s-%s — %s (du %s au %s)',
                    $s->getMatiere()?->getNom(),
                    $s->getJourSemaine(),
                    $s->getHeureDebut()?->format('H:i'),
                    $s->getHeureFin()?->format('H:i'),
                    $s->getProfesseur()?->getNom(),
                    $s->getDateDebut()?->format('d/m/Y'),
                    $s->getDateFin()?->format('d/m/Y')
                ),
                'help' => 'La séance doit être celle du groupe de l’étudiant.',
                'attr' => ['class' => 'form-select'],
            ])
            ->add('dateAbsence', DateType::class, [
                'label' => "Date de l'absence",
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'help' => 'Une date à laquelle la séance a eu lieu (bon jour, dans sa période, non annulée).',
                'attr' => ['class' => 'form-control'],
            ])
            ->add('justifiee', CheckboxType::class, [
                'label' => 'Absence justifiée',
                'required' => false,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Absence::class,
        ]);
    }
}
