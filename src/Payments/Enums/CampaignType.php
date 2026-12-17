<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Enums;

/**
 * The kind of a campaign's discount (config.campaign.type).
 */
enum CampaignType: string
{
    case RESTRICT = 'restrict';
    case CLIENT_DISCOUNT = 'client_discount';
}
