<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\RegistrationFormType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mailer\MailerInterface;

class RegistrationController extends AbstractController
{
    #[Route('/register', name: 'app_register')]
    public function register(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $em,
        MailerInterface $mailer,
        VerifyEmailHelperInterface $verifyEmailHelper
    ): Response {
        $user = new User();
        $form = $this->createForm(RegistrationFormType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Hash password
            $hashedPassword = $passwordHasher->hashPassword(
                $user,
                $form->get('plainPassword')->getData()
            );
            $user->setPassword($hashedPassword);
            $user->setIsVerified(false);

            $em->persist($user);
            $em->flush();

            // Générer le lien de validation
            $signatureComponents = $verifyEmailHelper->generateSignature(
                'app_verify_email',
                $user->getId(),
                $user->getEmail()
            );

            // Envoi du mail
            $email = (new Email())
                ->from('no-reply@monsite.fr')
                ->to($user->getEmail())
                ->subject('Confirmation de ton compte')
                ->html("<p>Clique sur ce lien pour valider ton compte : 
                        <a href='" . $signatureComponents->getSignedUrl() . "'>Confirmer</a></p>");

            $mailer->send($email);

            $this->addFlash('success', 'Ton compte a été créé. Vérifie tes emails !');

            return $this->redirectToRoute('app_login');
        }

        return $this->render('registration/register.html.twig', [
            'registrationForm' => $form->createView(),
        ]);
    }

    #[Route('/verify/email', name: 'app_verify_email')]
    public function verifyUserEmail(
        Request $request,
        EntityManagerInterface $em,
        VerifyEmailHelperInterface $verifyEmailHelper
    ): Response {
        $id = $request->get('id');
        if (!$id) {
            throw $this->createNotFoundException();
        }

        $user = $em->getRepository(User::class)->find($id);
        if (!$user) {
            throw $this->createNotFoundException();
        }

        // Vérifie le lien
        $verifyEmailHelper->validateEmailConfirmation(
            $request->getUri(),
            $id,
            $user->getEmail()
        );

        $user->setIsVerified(true);
        $em->flush();

        $this->addFlash('success', 'Ton compte est validé, tu peux te connecter !');

        return $this->redirectToRoute('app_login');
    }
}
