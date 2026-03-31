<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('can login and receive a token', function () {
    $user = User::factory()->create([
        'email' => 'demo@example.com',
        'password' => 'secret123',
    ]);

    $response = $this->postJson('/api/login', [
        'email' => $user->email,
        'password' => 'secret123',
    ]);

    $response
        ->assertOk()
        ->assertJsonStructure(['token']);
});

it('can create and list activities when authenticated', function () {
    Storage::fake('public');

    $user = User::factory()->create([
        'password' => 'secret123',
    ]);

    $login = $this->postJson('/api/login', [
        'email' => $user->email,
        'password' => 'secret123',
    ])->assertOk();

    $token = $login->json('token');

    $create = $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/activities', [
            'title' => 'Visit Client A',
            'description' => 'Weekly check-in',
            'latitude' => -6.200000,
            'longitude' => 106.816666,
            'photo' => UploadedFile::fake()->image('photo.jpg'),
        ]);

    $create
        ->assertStatus(201)
        ->assertJsonStructure([
            'id',
            'title',
            'description',
            'latitude',
            'longitude',
            'photo_url',
            'created_at',
        ]);

    $list = $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/activities');

    $list
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                ['id', 'title', 'description', 'latitude', 'longitude', 'photo_url', 'created_at'],
            ],
        ]);
});
