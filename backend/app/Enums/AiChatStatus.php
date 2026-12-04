<?php

namespace App\Enums;

enum AiChatStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
    case Failed = 'failed';
}
