<?php

namespace App\Twig;

use App\Service\ProseMirrorToolbarRegistry;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class ProseMirrorExtension extends AbstractExtension
{
    private ProseMirrorToolbarRegistry $proseMirrorToolbarRegistry;

    public function __construct(ProseMirrorToolbarRegistry $proseMirrorToolbarRegistry)
    {
        $this->proseMirrorToolbarRegistry = $proseMirrorToolbarRegistry;
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('prosemirror_toolbar_profile', [$this, 'resolveToolbarProfile']),
        ];
    }

    /**
     * @return array{label: string, items: list<array<string, string>>}
     */
    public function resolveToolbarProfile(string $profileId): array
    {
        return $this->proseMirrorToolbarRegistry->getProfile($profileId);
    }
}