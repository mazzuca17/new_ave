<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class IdentidadPersonalService
{
    public const CAMPOS = ['fecha_nacimiento', 'genero', 'direccion', 'telefono', 'nacionalidad', 'image_profile'];

    public function prepararDocumento(Request $request): void
    {
        $numero = $request->input('numero_documento', $request->input('dni'));
        if (is_string($numero)) { $numero = mb_strtoupper(trim($numero)); }
        if ($request->filled('dni') && $request->filled('numero_documento')
            && (!is_string($request->dni) || mb_strtoupper(trim($request->dni)) !== $numero)) {
            throw ValidationException::withMessages(['numero_documento' => 'Los documentos informados son contradictorios.']);
        }
        $tipo = $request->input('tipo_documento');
        $pais = $request->input('pais_documento');
        $request->merge([
            'numero_documento' => $numero,
            'tipo_documento' => is_string($tipo) ? mb_strtolower(trim($tipo)) : $tipo,
            'pais_documento' => is_string($pais) ? mb_strtoupper(trim($pais)) : $pais,
        ]);
    }

    public function reglasDocumento(): array
    {
        return [
            'numero_documento' => 'required|string|max:255',
            'tipo_documento' => 'required|string|in:dni,pasaporte,cedula,otro',
            'pais_documento' => 'required|string|size:2|regex:/^[A-Z]{2}$/',
        ];
    }

    public function datosGlobales(array $datos): array
    {
        $campos = array_diff(self::CAMPOS, ['image_profile']);
        return array_intersect_key($datos, array_flip(array_merge($campos, ['numero_documento', 'tipo_documento', 'pais_documento'])));
    }

    public function validarDocumentoDisponible(array $datos): void
    {
        $existentes = User::where('numero_documento', $datos['numero_documento'])->lockForUpdate()->get();
        foreach ($existentes as $usuario) {
            if (!$usuario->tipo_documento || !$usuario->pais_documento
                || ($usuario->tipo_documento === $datos['tipo_documento'] && $usuario->pais_documento === $datos['pais_documento'])) {
                throw ValidationException::withMessages(['numero_documento' => 'No se pudo completar el alta con los datos informados. Podés solicitar una vinculación con aceptación del titular.']);
            }
        }
    }

    public function crearUsuario(array $datos): User
    {
        $this->validarDocumentoDisponible($datos);
        try {
            return User::create($datos);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) !== 1062) { throw $e; }
            $campo = str_contains($e->getMessage(), 'users_email_unique') ? 'email' : 'numero_documento';
            throw ValidationException::withMessages([$campo => 'No se pudo completar el alta con los datos informados. No se vincularon cuentas.']);
        }
    }

    public function protegerDatosGlobales(Request $request, User $usuario): void
    {
        foreach (['password', 'password_confirmation', 'remember_token', 'email_verified_at', 'user_id', 'school_user_id', 'school_id', 'profile_photo'] as $campo) {
            if ($request->exists($campo) || $request->hasFile($campo)) {
                abort(403, 'La administracion institucional no puede modificar credenciales ni vinculos globales.');
            }
        }
        $campos = array_merge(self::CAMPOS, ['name', 'last_name', 'email', 'numero_documento', 'tipo_documento', 'pais_documento', 'dni']);
        foreach ($campos as $campo) {
            if (!$request->exists($campo) && !$request->hasFile($campo)) { continue; }
            $valor = $request->input($campo);
            $actual = $usuario->getAttribute($campo === 'dni' ? 'numero_documento' : $campo);
            if ($request->hasFile($campo) || (!is_scalar($valor) && $valor !== null) || (string) $valor !== (string) $actual) {
                abort(403, 'La modificacion de datos personales globales requiere autorizacion de la persona titular.');
            }
        }
    }
}
