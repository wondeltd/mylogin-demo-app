<?php

namespace App\Http\Controllers;

use App\Identity\OidcFlow;
use App\Models\IdentityClient;
use App\Models\IdentityFlow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class IdentityController extends Controller
{
    public function index(): View
    {
        $flowId = session('identity.flow');

        return view('identity.index', [
            'clients' => IdentityClient::orderBy('name')->get(),
            'flow'    => is_string($flowId) ? IdentityFlow::with('client')->find($flowId) : null,
        ]);
    }

    public function start(IdentityClient $client, OidcFlow $oidc): RedirectResponse
    {
        $oidc->start($client);

        return to_route('identity.index');
    }

    public function launch(Request $request, IdentityClient $client, OidcFlow $oidc): RedirectResponse
    {
        $oidc->launch($request, $client);

        return to_route('identity.index');
    }

    public function callback(Request $request, IdentityClient $client, OidcFlow $oidc): RedirectResponse
    {
        $log = $oidc->finish($request, $client);

        return $log->flow->status === IdentityFlow::SIGNED_IN ? to_route('dashboard') : to_route('identity.index');
    }
}
