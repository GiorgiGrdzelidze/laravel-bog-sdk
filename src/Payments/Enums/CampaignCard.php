<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Enums;

/**
 * The card type a campaign's discount applies to (config.campaign.card).
 */
enum CampaignCard: string
{
    case VISA = 'visa';
    case MC = 'mc';
    case SOLO = 'solo';
}
