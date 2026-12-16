<?php

namespace App\Controller;

use App\Entity\Experience;
use App\Form\ExperienceType;
use App\Service\ArrayService;
use App\Service\FileSystem\FileManagerInterface;
use App\Traits\FlashMessageTrait;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerAwareTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @psalm-api
 */
class ExperienceController extends AbstractController
{
    use FlashMessageTrait;
    use LoggerAwareTrait;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        private readonly ParameterBagInterface $parameterBag,
        private readonly FileManagerInterface $fileManager,
        private readonly ArrayService $arrayService,
    ) {
    }

    public function index(): Response
    {
        $experience = $this->entityManager->getRepository(Experience::class)->findAll();

        return $this->render('experience/table.html.twig', [
            'experiences' => $experience,
            'title' => $this->translator->trans('Experiences', [], 'experience'),
        ]);
    }

    public function create(Request $request): Response
    {
        $experience = new Experience();
        $form = $this->createForm(ExperienceType::class, $experience);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $file = $form->get('image')->getData();
            if ($file) {
                $file = $this->fileManager->save($file, $this->parameterBag->get('images_experience'));
                $experience->setImage($file);
            }
            $this->entityManager->persist($experience);
            $this->entityManager->flush();

            return $this->redirectToRoute('experience-list');
        }

        return $this->render('experience/create.html.twig', [
            'title' => $this->translator->trans('Add working place', [], 'experience'),
            'form' => $form->createView(),
            'submit' => $this->translator->trans('Create'),
        ]);
    }

    public function update(Request $request): Response
    {
        $experience = $this->entityManager->getRepository(Experience::class)->find((int) $request->get('id'));
        $form = $this->createForm(ExperienceType::class, $experience);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $file = $form->get('image')->getData();
            if ($file) {
                $fileName = $this->fileManager->save($file, $this->parameterBag->get('images_experience'));
                if ($experience->getImage()) {
                    $this->fileManager->remove($experience->getImage(), $this->parameterBag->get('images_experience'));
                }
                $experience->setImage($fileName);
            }
            $this->entityManager->flush();

            return $this->redirectToRoute('experience-list');
        } else {
            $this->entityManager->detach($experience);
        }

        return $this->render('experience/create.html.twig', [
            'title' => $this->translator->trans('Update working place', [], 'experience'),
            'form' => $form->createView(),
            'experience' => $experience,
            'submit' => $this->translator->trans('Update'),
        ]);
    }

    public function tree(Request $request): Response
    {
        $experiences = $this->entityManager->getRepository(Experience::class)->findBy(
            ['locale' => $request->getLocale()],
            ['fromDate' => 'DESC']
        );

        return $this->render('experience/tree.html.twig', [
            'title' => $this->translator->trans('My working experience', [], 'experience'),
            'experiences' => $experiences,
        ]);
    }

    public function delete(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('delete-experience', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $ids = $this->arrayService->getIntegerIds($request->request->all()['id'] ?? null);
        if (count($ids)) {
            /**
             * @var Experience[] $experiences
             */
            $experiences = $this->entityManager->getRepository(Experience::class)->findBy(['id' => $ids]);
            if (count($experiences)) {
                foreach ($experiences as $experience) {
                    if ($experience->getImage()) {
                        $this->fileManager->remove($experience->getImage(), $this->parameterBag->get('images_experience'));
                    }
                    $this->entityManager->remove($experience);
                    $this->logger->debug('Experience "'.$experience->getName().'" removed.');
                }
                $this->entityManager->flush();
            }
        }

        return $this->redirectToRoute('experience-list');
    }
}
