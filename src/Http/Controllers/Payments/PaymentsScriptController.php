<?php

namespace Statamic\FormsPro\Http\Controllers\Payments;

use Statamic\Exceptions\NotFoundHttpException;
use Statamic\Http\Controllers\Controller;

/**
 * Serves the payment field's JavaScript, so it works without publishing any assets.
 */
class PaymentsScriptController extends Controller
{
    public function __invoke()
    {
        $path = __DIR__.'/../../../../resources/dist/frontend/forms-pro-payments.js';

        throw_unless(file_exists($path), NotFoundHttpException::class);

        return response()->file($path, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
