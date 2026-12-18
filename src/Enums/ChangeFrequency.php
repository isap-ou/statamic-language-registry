<?php

namespace Isapp\LanguageRegistry\Enums;

/**
 * The `changefreq` values of a sitemap entry.
 */
enum ChangeFrequency: string
{
    case Always = 'always';
    case Hourly = 'hourly';
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';
    case Yearly = 'yearly';
    case Never = 'never';
}
