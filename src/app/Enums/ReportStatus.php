<?php

namespace App\Enums;

enum ReportStatus: string
{
    case Processing = 'processing';
    case Completed = 'completed';
    case Error = 'error';
}
