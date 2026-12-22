<?php

namespace App\Enums;

enum ProfileChangeStatus: string
{
    case PendingInvitation = 'pending_invitation';
    case PendingEmailVerification = 'pending_email_verification';
    case PendingMfaSetup = 'pending_mfa_setup';
    case Active = 'active';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
}
