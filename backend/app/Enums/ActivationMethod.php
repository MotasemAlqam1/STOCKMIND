<?php

namespace App\Enums;

enum ActivationMethod: string
{
    case Manual = 'manual';
    case Stripe = 'stripe';
}
