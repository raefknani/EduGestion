<?php

namespace App\Tests\Form;

use App\Entity\Etudiant;
use App\Entity\Groupe;
use App\Entity\User;
use App\Form\EtudiantType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class EtudiantTypeTest extends KernelTestCase
{
    public function testCreateFormIncludesAccountFieldsButNotUserSelection(): void
    {
        self::bootKernel();

        $form = static::getContainer()
            ->get('form.factory')
            ->create(EtudiantType::class, new Etudiant(), ['is_edit' => false]);

        foreach (['nom', 'prenom', 'matricule', 'groupe', 'email', 'plainPassword'] as $field) {
            self::assertTrue($form->has($field), sprintf('Expected creation field "%s".', $field));
        }

        self::assertFalse($form->has('user'));
    }

    public function testEditFormOnlySubmitsStudentFieldsAndPreservesAssociations(): void
    {
        self::bootKernel();

        $student = new Etudiant();
        $group = new Groupe();
        $user = new User();
        $student->setGroupe($group)->setUser($user);

        $form = static::getContainer()
            ->get('form.factory')
            ->create(EtudiantType::class, $student, ['is_edit' => true]);

        self::assertSame(['nom', 'prenom', 'matricule'], array_values(array_filter(
            array_keys($form->all()),
            static fn (string $field): bool => $field !== '_token',
        )));

        $form->submit([
            'nom' => 'Nouveau nom',
            'prenom' => 'Nouveau prénom',
            'matricule' => 'MAT-2026',
        ]);

        self::assertSame($group, $student->getGroupe());
        self::assertSame($user, $student->getUser());
    }
}
