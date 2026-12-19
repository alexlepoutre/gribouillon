<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class LegalController extends AbstractController
{
    #[Route('/confidentialite', name: 'app_privacy', methods: ['GET'])]
    public function privacy(): Response
    {
        return $this->render('legal/privacy.html.twig');
    }

    #[Route('/cgu', name: 'app_terms', methods: ['GET'])]
    public function terms(): Response
    {
        return $this->render('legal/terms.html.twig');
    }

    #[Route('/mentions-legales', name: 'app_legal_notice', methods: ['GET'])]
    public function legalNotice(): Response
    {
        return $this->render('legal/notice.html.twig');
    }

    #[Route('/support', name: 'app_support', methods: ['GET'])]
    public function support(): Response
    {
        return $this->render('legal/support.html.twig');
    }

    /** Chemins ouverts directement dans l'app mobile (Universal Links / App Links). */
    private const APP_LINK_PATHS = ['/c/*', '/note/*', '/dashboard'];

    /** iOS Universal Links : https://developer.apple.com/documentation/xcode/supporting-associated-domains */
    #[Route('/.well-known/apple-app-site-association', name: 'app_aasa', methods: ['GET'])]
    public function appleAppSiteAssociation(
        #[Autowire('%env(APPLE_TEAM_ID)%')] string $teamId,
        #[Autowire('%env(MOBILE_APP_ID)%')] string $appId,
    ): JsonResponse {
        if ('' === $teamId) {
            throw $this->createNotFoundException();
        }

        return new JsonResponse([
            'applinks' => [
                'details' => [[
                    'appIDs' => [$teamId.'.'.$appId],
                    'components' => array_map(fn (string $p) => ['/' => $p], self::APP_LINK_PATHS),
                ]],
            ],
        ]);
    }

    /** Android App Links : https://developer.android.com/training/app-links/verify-android-applinks */
    #[Route('/.well-known/assetlinks.json', name: 'app_assetlinks', methods: ['GET'])]
    public function assetLinks(
        #[Autowire('%env(ANDROID_CERT_SHA256)%')] string $fingerprints,
        #[Autowire('%env(MOBILE_APP_ID)%')] string $appId,
    ): JsonResponse {
        $fingerprints = array_values(array_filter(array_map('trim', explode(',', $fingerprints))));
        if (!$fingerprints) {
            throw $this->createNotFoundException();
        }

        return new JsonResponse([[
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => [
                'namespace' => 'android_app',
                'package_name' => $appId,
                'sha256_cert_fingerprints' => $fingerprints,
            ],
        ]]);
    }
}
