<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ClientResource;
use App\Models\Client;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ClientController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $clients = Client::query()
            ->when(!$request->boolean('include_archived'), fn ($query) => $query->where('is_active', true))
            ->orderBy('name')
            ->get();

        return ClientResource::collection($clients)->response();
    }

    public function store(Request $request): JsonResponse
    {
        $this->normalizeInput($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('clients', 'email')],
        ]);

        $client = Client::create([
            'id' => (string) Str::uuid(),
            ...$validated,
            'is_active' => true,
        ]);

        return ClientResource::make($client)->response()->setStatusCode(201);
    }

    public function show(Client $client): ClientResource
    {
        return ClientResource::make($client);
    }

    public function update(Request $request, Client $client): ClientResource
    {
        abort_unless($client->is_active, 409, 'Restore this client before editing it.');

        if (!$request->hasAny(['name', 'email'])) {
            throw ValidationException::withMessages([
                'client' => 'Provide a client name or email to update.',
            ]);
        }

        $this->normalizeInput($request);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:255',
                Rule::unique('clients', 'email')->ignore($client->id),
            ],
        ]);

        $client->update($validated);

        return ClientResource::make($client->refresh());
    }

    public function destroy(Client $client): ClientResource
    {
        $client->update(['is_active' => false]);

        return ClientResource::make($client->refresh());
    }

    public function restore(string $client): ClientResource
    {
        $model = Client::query()->findOrFail($client);
        $model->update(['is_active' => true]);

        return ClientResource::make($model->refresh());
    }

    private function normalizeInput(Request $request): void
    {
        $name = $request->input('name');
        $email = $request->input('email');

        if (is_string($name)) {
            $request->merge(['name' => trim($name)]);
        }

        if (is_string($email)) {
            $request->merge(['email' => mb_strtolower(trim($email))]);
        }
    }
}
