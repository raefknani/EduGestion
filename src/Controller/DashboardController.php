<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class DashboardController extends AbstractController
{
    #[Route('/admin', name: 'app_admin_dashboard')]
    #[IsGranted('ROLE_ADMIN')]
    public function admin(): Response
    {
        return $this->render('dashboard/admin.html.twig');
    }

    #[Route('/student', name: 'app_student_dashboard')]
    #[IsGranted('ROLE_STUDENT')]
    public function student(): Response
    {
        return $this->render('dashboard/student.html.twig');
    }

    #[Route('/professor', name: 'app_professor_dashboard')]
    #[IsGranted('ROLE_PROFESSOR')]
    public function professor(): Response
    {
        return $this->render('dashboard/professor.html.twig');
    }
}