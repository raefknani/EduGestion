<?php

namespace App\Form;

use App\Entity\Note;
use App\Entity\Etudiant;
use App\Entity\Matiere;
use App\Entity\Professeur;
use App\Repository\EtudiantRepository;
use App\Repository\MatiereRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class NoteType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('etudiant', EntityType::class, [
                'class' => Etudiant::class,
                'label' => 'Étudiant',
                'placeholder' => 'Choisir un étudiant',
                'query_builder' => static function (EtudiantRepository $repository) use ($options) {
                    $query = $repository->createQueryBuilder('e')
                        ->leftJoin('e.groupe', 'g')->addSelect('g')
                        ->orderBy('e.nom', 'ASC')->addOrderBy('e.prenom', 'ASC');

                    if ($options['professeur'] !== null) {
                        $query
                            ->andWhere('IDENTITY(e.groupe) IN (SELECT IDENTITY(s.groupe) FROM App\Entity\Seance s WHERE s.professeur = :professeur)')
                            ->setParameter('professeur', $options['professeur']);
                    }

                    return $query;
                },
                'choice_label' => static fn (Etudiant $etudiant): string => \sprintf(
                    '%s %s — %s (%s)',
                    mb_strtoupper((string) $etudiant->getNom()),
                    $etudiant->getPrenom(),
                    $etudiant->getMatricule(),
                    $etudiant->getGroupe()?->getNom() ?? 'sans groupe'
                ),
                'attr' => ['class' => 'form-select'],
            ])
            ->add('matiere', EntityType::class, [
                'class' => Matiere::class,
                'label' => 'Matière',
                'placeholder' => 'Choisir une matière',
                'query_builder' => static function (MatiereRepository $repository) use ($options) {
                    $query = $repository->createQueryBuilder('m')->orderBy('m.nom', 'ASC');

                    if ($options['professeur'] !== null) {
                        $query
                            ->andWhere('m.id IN (SELECT IDENTITY(s.matiere) FROM App\Entity\Seance s WHERE s.professeur = :professeur)')
                            ->setParameter('professeur', $options['professeur']);
                    }

                    return $query;
                },
                'choice_label' => 'nom',
                'attr' => ['class' => 'form-select'],
            ])
            ->add('evaluation', TextType::class, [
                'label' => "Intitulé de l'évaluation",
                'attr' => ['class' => 'form-control', 'maxlength' => 120, 'placeholder' => 'Ex. Examen de mi-semestre'],
            ])
            ->add('typeEvaluation', ChoiceType::class, [
                'label' => "Type d'évaluation",
                'placeholder' => 'Choisir un type',
                'choices' => [
                    'Examen' => 'examen',
                    'Devoir' => 'devoir',
                    'Contrôle' => 'controle',
                ],
                'attr' => ['class' => 'form-select'],
            ])
            ->add('dateEvaluation', DateType::class, [
                'label' => "Date de l'évaluation",
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'attr' => ['class' => 'form-control'],
            ])
            ->add('note', NumberType::class, [
                'label' => 'Note / 20',
                'scale' => 2,
                'attr' => ['class' => 'form-control', 'min' => 0, 'max' => 20, 'step' => 0.01],
            ])
        ;

        if ($options['admin_mode']) {
            $builder->add('professeur', EntityType::class, [
                'class' => Professeur::class,
                'label' => 'Professeur responsable',
                'placeholder' => 'Choisir un professeur',
                'choice_label' => static fn (Professeur $professeur): string => \sprintf(
                    '%s %s',
                    $professeur->getPrenom(),
                    $professeur->getNom()
                ),
                'attr' => ['class' => 'form-select'],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Note::class,
            'admin_mode' => false,
            'professeur' => null,
        ]);
        $resolver->setAllowedTypes('admin_mode', 'bool');
        $resolver->setAllowedTypes('professeur', [Professeur::class, 'null']);
    }
}
