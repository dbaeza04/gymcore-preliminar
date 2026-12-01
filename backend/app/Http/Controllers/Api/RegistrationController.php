<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RegistrationController extends Controller
{
    public function __invoke(Request $request)
    {
        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => Str::lower(trim($email))]);
        }

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => ['bail', 'required', 'string', 'min:12', 'confirmed', function ($attribute, $value, $fail) {
                if (strlen($value) > 72 || str_contains($value, chr(0))) {
                    $fail('La contraseña debe tener como máximo 72 bytes y no puede contener caracteres nulos.');
                }
            }],
        ], [], ['name' => 'nombre', 'email' => 'correo', 'password' => 'contraseña']);

        try {
            $user = User::create($data + ['role' => 'client', 'onboarding_completed' => false]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Ese correo ya está registrado.']);
        }

        return response()->json([
            'token' => $user->createToken('gymcore')->plainTextToken,
            'user' => $user->refresh(),
            'onboarding_required' => true,
        ], 201);
    }
}
