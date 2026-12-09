<?php

namespace App\Twig;

use App\Service\AcmsIdIncrementService;
use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;

class AcmsIdIncrementExtension extends AbstractExtension implements GlobalsInterface
{
    private AcmsIdIncrementService $acmsIdIncrementService;

    public function __construct(AcmsIdIncrementService $acmsIdIncrementService)
    {
        $this->acmsIdIncrementService = $acmsIdIncrementService;
    }

    /**
     * @return array<string, mixed>
     */
    public function getGlobals(): array
    {
        $counter = $this->acmsIdIncrementService->displayCounterForSidebar();

        return [
            'acms_id_counter_current' => $counter['current'],
            'acms_id_counter_next' => $counter['next'],
        ];
    }
}