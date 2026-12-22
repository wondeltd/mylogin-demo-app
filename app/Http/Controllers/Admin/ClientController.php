<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\IdentityClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ClientController extends Controller
{
    public function index(): View
    {
        return view('admin.clients.index', [
            'clients' => IdentityClient::orderBy('name')->get(),
            'admins'  => Admin::orderBy('email')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.clients.form', ['client' => new IdentityClient(['scopes' => 'openid profile email'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $client = IdentityClient::create($this->validated($request, null));

        return to_route('admin.clients.index')->with('status', "Saved {$client->name}.");
    }

    public function edit(IdentityClient $client): View
    {
        return view('admin.clients.form', ['client' => $client]);
    }

    public function update(Request $request, IdentityClient $client): RedirectResponse
    {
        $client->update($this->validated($request, $client));

        return to_route('admin.clients.index')->with('status', "Saved {$client->name}.");
    }

    public function destroy(IdentityClient $client): RedirectResponse
    {
        $client->delete();

        return to_route('admin.clients.index')->with('status', "Deleted {$client->name}.");
    }

    private function validated(Request $request, ?IdentityClient $client): array
    {
        $data = $request->validate([
            'name'          => ['required', 'string', 'max:255'],
            'slug'          => ['required', 'string', 'alpha_dash:ascii', 'max:64', Rule::unique('identity_clients', 'slug')->ignore($client)],
            'issuer'        => ['required', 'string', 'url:https', 'max:255'],
            'client_id'     => ['required', 'string', 'max:255'],
            'client_secret' => [$client === null ? 'required' : 'nullable', 'string', 'max:1000'],
            'scopes'        => ['required', 'string', 'max:255', 'regex:/(^|\s)openid(\s|$)/'],
        ], [
            'scopes.regex' => 'The scopes must include openid.',
        ]);

        $data['issuer'] = rtrim($data['issuer'], '/');

        if (($data['client_secret'] ?? null) === null) {
            unset($data['client_secret']);
        }

        return $data;
    }
}
