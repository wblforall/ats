<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Penjaga halaman internal. Argumen filter dipakai sebagai daftar peran yang
 * diizinkan, mis. `auth:superadmin,hr_admin`; tanpa argumen berarti cukup login.
 */
class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = service('session');

        if (! $session->has('user_id')) {
            /* Hanya halaman biasa; kembali ke alamat POST berakhir 404. */
            if ($request->is('get')) {
                $session->set('redirect_after_login', current_url());
            }

            return redirect()->to(site_url('login'))
                ->with('error', 'Silakan masuk terlebih dahulu.');
        }

        /* Akun dibaca ulang tiap permintaan: yang dinonaktifkan, dihapus, atau
           sandinya diganti langsung keluar, dan perubahan peran/unit langsung
           berlaku -- bukan menunggu sesinya habis dua jam lagi. */
        $user = model(\App\Models\UserModel::class)->find((int) $session->get('user_id'));
        if (! $user || (int) $user['is_active'] !== 1
            || $session->get('user_stamp') !== \App\Models\UserModel::stamp($user)) {
            $session->remove(['user_id', 'user_name', 'user_email', 'user_role', 'unit_id', 'unit_name', 'user_stamp']);

            return redirect()->to(site_url('login'))
                ->with('error', 'Sesi Anda sudah berakhir. Silakan masuk lagi.');
        }
        $unitId = $user['unit_id'] !== null ? (int) $user['unit_id'] : null;
        if ($user['role'] !== $session->get('user_role') || $unitId !== $session->get('unit_id')) {
            $session->set([
                'user_role' => $user['role'],
                'unit_id'   => $unitId,
                'unit_name' => $unitId ? (model(\App\Models\UnitModel::class)->find($unitId)['name'] ?? 'Semua Unit') : 'Semua Unit',
            ]);
        }

        if ($arguments && ! in_array($session->get('user_role'), $arguments, true)) {
            return redirect()->to(site_url('dashboard'))
                ->with('error', 'Anda tidak punya akses ke halaman tersebut.');
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
