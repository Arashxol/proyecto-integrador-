<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\AuditoriaLog;
use App\Models\Paciente;
use App\Libraries\Validaciones;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AdminController extends Controller
{
    public function usuarios(Request $request)
    {
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:150'],
            'rol' => ['nullable', 'in:Administrador,Recepcionista,Bioquimico,Paciente'],
            'activo' => ['nullable', 'in:0,1'],
        ]);
        $usuarios = User::query()
            ->when($request->filled('buscar'), function ($query) use ($filtros) {
                $patron = '%'.$filtros['buscar'].'%';
                $query->where(fn ($users) => $users->where('name', 'like', $patron)->orWhere('email', 'like', $patron));
            })
            ->when($filtros['rol'] ?? null, fn ($query, $rol) => $query->where('rol', $rol))
            ->when($request->filled('activo'), fn ($query) => $query->where('activo', $filtros['activo']))
            ->orderBy('rol')->orderBy('name')->orderBy('id')->paginate(15)->withQueryString();
        $logs = AuditoriaLog::with('user')->latest()->take(20)->get();
        return view('admin.usuarios', compact('usuarios', 'logs', 'filtros'));
    }

    public function crearUsuario(Request $request)
    {
        $validacion = Validaciones::validarUsuario($request->all());
        if(!$validacion['valido']) {
            return redirect()->back()->withErrors($validacion['errores'])->withInput();
        }
        $datos = $validacion['datos'];

        $user = User::create([
            'name' => $datos['name'],
            'email' => $datos['email'],
            'password' => Hash::make($datos['password']),
            'rol' => $datos['rol'],
            'activo' => $datos['activo'],
        ]);
        AuditoriaLog::registrar('Creación usuario', 'users', $user->id, "Rol: {$datos['rol']} Email: {$datos['email']}");
        return redirect()->back()->with('success', "Usuario {$datos['name']} ({$datos['rol']}) creado.");
    }

    public function toggleActivo($id)
    {
        $user = User::findOrFail($id);
        $user->activo = !$user->activo;
        $user->save();
        AuditoriaLog::registrar($user->activo ? 'Activación usuario' : 'Desactivación usuario', 'users', $user->id);
        return redirect()->back()->with('success', 'Estado actualizado.');
    }

    public function pacientes(Request $request)
    {
        $filtros = $request->validate(['buscar' => ['nullable', 'string', 'max:150']]);
        $pacientes = Paciente::with('cuentaPortal')->withCount('ordenes')
            ->when($request->filled('buscar'), function ($query) use ($filtros) {
                $patron = '%'.$filtros['buscar'].'%';
                $query->where(fn ($pacientes) => $pacientes->where('nombre_completo', 'like', $patron)
                    ->orWhere('ci', 'like', $patron)
                    ->orWhere('email', 'like', $patron));
            })
            ->orderBy('nombre_completo')->orderBy('id')->paginate(15)->withQueryString();
        $correos = $pacientes->getCollection()->pluck('email')->filter()->unique()->values();
        $cuentasPortal = User::where('rol', 'Paciente')
            ->whereDoesntHave('fichaPaciente')
            ->whereIn('email', $correos)
            ->get(['id', 'email'])
            ->keyBy(fn ($cuenta) => strtolower($cuenta->email));

        return view('admin.pacientes', compact('pacientes', 'filtros', 'cuentasPortal'));
    }

    public function actualizarPortal(Request $request, Paciente $paciente)
    {
        $datos = $request->validate(['accion' => ['required', 'in:vincular,desvincular']]);
        $vincular = $datos['accion'] === 'vincular';

        DB::transaction(function () use ($paciente, $vincular) {
            $ficha = Paciente::lockForUpdate()->findOrFail($paciente->id);
            if ($vincular === ($ficha->portal_user_id !== null)) {
                return;
            }

            $cuenta = null;
            if ($vincular && $ficha->email) {
                $cuenta = User::where('rol', 'Paciente')->where('email', $ficha->email)->lockForUpdate()->first();
            }
            if ($vincular && (!$cuenta || $cuenta->fichaPaciente()->exists())) {
                throw ValidationException::withMessages(['portal' => 'No hay una cuenta de paciente disponible con el correo de esta ficha.']);
            }

            $ficha->cuentaPortal()->associate($cuenta);
            $ficha->save();
            AuditoriaLog::registrar($vincular ? 'Vinculación de portal paciente' : 'Desvinculación de portal paciente', 'pacientes', $ficha->id);
        });

        return back()->with('success', $vincular ? 'Cuenta vinculada al portal del paciente.' : 'Cuenta desvinculada del portal.');
    }

    public function logs(Request $request)
    {
        $query = AuditoriaLog::with('user')->latest();
        if ($request->filled('accion')) {
            $query->where('accion', 'like', '%'.$request->accion.'%');
        }
        if ($request->filled('usuario')) {
            $query->whereHas('user', fn($q) => $q->where('name','like','%'.$request->usuario.'%')->orWhere('email','like','%'.$request->usuario.'%'));
        }
        if ($request->filled('desde')) {
            $query->whereDate('created_at', '>=', $request->desde);
        }
        if ($request->filled('hasta')) {
            $query->whereDate('created_at', '<=', $request->hasta);
        }
        $logs = $query->paginate(25)->withQueryString();
        return view('admin.logs', compact('logs'));
    }

    public function backups(Request $request)
    {
        $filtros = $request->validate(['buscar' => ['nullable', 'string', 'max:150']]);
        $dir = storage_path('app/backups');
        $files = collect();
        if (is_dir($dir)) {
            $files = collect(scandir($dir))
                ->filter(fn($f) => str_ends_with($f, '.sql') || str_ends_with($f, '.gz') || str_ends_with($f, '.json'))
                ->when($request->filled('buscar'), fn ($archivos) => $archivos->filter(
                    fn ($nombre) => str_contains(strtolower($nombre), strtolower($filtros['buscar']))
                ))
                ->map(fn($f) => [
                    'name' => $f,
                    'size' => round(filesize($dir.DIRECTORY_SEPARATOR.$f)/1024, 2).' KB',
                    'date' => date('Y-m-d H:i:s', filemtime($dir.DIRECTORY_SEPARATOR.$f)),
                ])
                ->sortByDesc('date')
                ->values();
        }
        return view('admin.backups', compact('files', 'filtros'));
    }

    public function generarBackup(Request $request)
    {
        $dir = storage_path('app/backups');
        if (!is_dir($dir)) mkdir($dir, 0777, true);

        $filename = 'backup_laboratorio_pii_'.date('Y-m-d_H-i-s').'.sql';
        $filepath = $dir.DIRECTORY_SEPARATOR.$filename;

        $db = config('database.connections.mysql.database');
        $host = config('database.connections.mysql.host');
        $port = config('database.connections.mysql.port');
        $user = config('database.connections.mysql.username');
        $pass = config('database.connections.mysql.password');

        $dumpPaths = [
            'C:\\xampp\\mysql\\bin\\mysqldump.exe',
            'C:\\xampp\\mysql\\bin\\mysqldump',
            '/opt/lampp/bin/mysqldump',
            '/usr/bin/mysqldump',
            'mysqldump',
        ];

        $mysqldump = null;
        foreach ($dumpPaths as $p) {
            if ($p === 'mysqldump') { $mysqldump = $p; break; }
            if (file_exists($p)) { $mysqldump = '"'.$p.'"'; break; }
        }

        $success = false;
        $msg = '';

        if ($mysqldump) {
            $passArg = $pass ? "-p\"{$pass}\"" : "";
            $cmd = "{$mysqldump} -h {$host} -P {$port} -u {$user} {$passArg} {$db} --routines --events --single-transaction 2>&1 > \"{$filepath}\"";
            @exec($cmd, $output, $code);
            if ($code === 0 && file_exists($filepath) && filesize($filepath) > 100) {
                $success = true;
                $msg = "Backup SQL generado correctamente.";
            }
        }

        if (!$success) {
            try {
                $tables = \Illuminate\Support\Facades\DB::select('SHOW TABLES');
                $key = 'Tables_in_'.$db;
                $data = [];
                foreach ($tables as $t) {
                    $table = $t->$key ?? array_values((array)$t)[0];
                    $data[$table] = \Illuminate\Support\Facades\DB::table($table)->get()->toArray();
                }
                $jsonFile = str_replace('.sql', '.json', $filepath);
                file_put_contents($jsonFile, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                $filename = basename($jsonFile);
                $filepath = $jsonFile;
                $success = true;
                $msg = "mysqldump no disponible, se generó respaldo JSON.";
            } catch (\Exception $e) {
                $msg = "Error al generar backup: ".$e->getMessage();
            }
        }

        AuditoriaLog::registrar($success ? 'Generación de backup' : 'Intento fallido de backup', 'backups', null, $filename.' - '.$msg);

        if ($success) {
            return redirect()->route('admin.backups')->with('success', $msg.' Archivo: '.$filename.' ('.round(filesize($filepath)/1024,2).' KB)');
        }
        return redirect()->back()->withErrors(['backup' => $msg]);
    }

    public function descargarBackup($file)
    {
        $path = storage_path('app/backups'.DIRECTORY_SEPARATOR.basename($file));
        if (!file_exists($path)) abort(404, 'Backup no encontrado');
        AuditoriaLog::registrar('Descarga de backup', 'backups', null, $file);
        return response()->download($path);
    }
}
