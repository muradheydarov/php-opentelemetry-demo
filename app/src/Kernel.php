<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

/**
 * Symfony Application Kernel
 *
 * OpenTelemetry auto-instrumentation automatically instruments this kernel.
 * No manual instrumentation code is needed - the OpenTelemetry PHP extension
 * and auto-instrumentation packages handle everything automatically.
 */
class Kernel extends BaseKernel
{
    use MicroKernelTrait;
}
