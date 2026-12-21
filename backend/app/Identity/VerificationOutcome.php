<?php

namespace App\Identity;

enum VerificationOutcome: string
{
    case Verified = 'verified';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case Error = 'error';
}
