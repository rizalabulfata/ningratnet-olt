<?php

namespace App\Enums;

enum ProfileActionStatus: string
{
    case Verified = 'verified';
    case Unverified = 'unverified';
    case Unsupported = 'unsupported';
}
