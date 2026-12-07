<?php

namespace App\Form;

use App\Entity\Seance;
use App\Entity\Matiere;
use App\Entity\Professeur;
use App\Entity\Groupe;
use App\Entity\Salle;
use App\Repository\SalleRepository;

use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class SeanceType extends AbstractType
{
    public function buildForm(
        FormBuilderInterface $builder,
        array $options
    ): void {
        $builder

            ->add('matiere', EntityType::class, [
                'class' => Matiere::class,
                'choice_label' => 'nom',
                'label' => 'Matière',
                'placeholder' => 'Choisir une matière',
                'attr' => ['class' => 'form-select'],
            ])

            ->add('professeur', EntityType::class, [
                'class' => Professeur::class,
                'choice_label' => function (Professeur $professeur) {
                    return $professeur->getNom() . ' ' .
                           $professeur->getPrenom();
                },
                'label' => 'Professeur',
                'placeholder' => 'Choisir un professeur',
                'attr' => ['class' => 'form-select'],
            ])

            ->add('groupe', EntityType::class, [
                'class' => Groupe::class,
                'choice_label' => 'nom',
                'label' => 'Groupe',
                'placeholder' => 'Choisir un groupe',
                'attr' => ['class' => 'form-select'],
            ])

            ->add('salle', EntityType::class, [
                'class' => Salle::class,
                'query_builder' => static fn (SalleRepository $r) => $r->createQueryBuilder('s')->orderBy('s.numero', 'ASC'),
                'choice_label' => static fn (Salle $salle): string => sprintf(
                    '%s — %d places%s',
                    $salle->getNumero(),
                    $salle->getCapacite(),
                    $salle->isDisponible() === false ? ' (hors service)' : ''
                ),
                'choice_attr' => static fn (Salle $salle): array => [
                    'data-capacite' => $salle->getCapacite(),
                ],
                'help' => 'Les salles occupées sur ce créneau sont signalées ci-dessous.',
                'label' => 'Salle',
                'placeholder' => 'Choisir une salle',
                'attr' => ['class' => 'form-select'],
            ])

            ->add('jourSemaine', ChoiceType::class, [
                'label' => 'Jour de la semaine',
                'placeholder' => 'Choisir un jour',
                'choices' => [
                    'Lundi' => 'Lundi',
                    'Mardi' => 'Mardi',
                    'Mercredi' => 'Mercredi',
                    'Jeudi' => 'Jeudi',
                    'Vendredi' => 'Vendredi',
                    'Samedi' => 'Samedi',
                ],
                'attr' => ['class' => 'form-select'],
            ])

            ->add('heureDebut', TimeType::class, [
                'label' => 'Heure de début',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'attr' => ['class' => 'form-control'],
            ])

            ->add('heureFin', TimeType::class, [
                'label' => 'Heure de fin',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'attr' => ['class' => 'form-control'],
            ])

            ->add('dateDebut', DateType::class, [
                'label' => 'Date de début',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'attr' => ['class' => 'form-control'],
            ])

            ->add('dateFin', DateType::class, [
                'label' => 'Date de fin',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'attr' => ['class' => 'form-control'],
            ]);
    }

    public function configureOptions(
        OptionsResolver $resolver
    ): void {
        $resolver->setDefaults([
            'data_class' => Seance::class,
        ]);
    }
}