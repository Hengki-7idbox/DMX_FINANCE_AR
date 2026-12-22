<?php

namespace App\Http\Controllers;

use App\Models\MappingAccount;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MappingAccountController extends Controller
{
    public function index()
    {
        $branch = request('branch') ?? 'ALL';
        $jenis = request('jenis') ?? 'ALL';

        $accounts = MappingAccount::when($branch !== 'ALL', fn ($q) => $q->where('branch', $branch))
            ->when($jenis !== 'ALL', fn ($q) => $q->where('jenis', $jenis))
            ->orderBy('branch')
            ->orderBy('jenis')
            ->orderBy('kode_internal')
            ->get();

        return view('mapping-accounts.index', compact('accounts', 'branch', 'jenis'));
    }

    public function create()
    {
        $branches = ['JKT', 'SBY', 'ALL'];
        $jenis = [
            'BANK' => 'Rekening Bank',
            'DISCOUNT' => 'Diskon XML',
            'PPN' => 'Diskon PPN',
            'OTHER' => 'Lain-lain',
        ];

        return view('mapping-accounts.create', compact('branches', 'jenis'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'branch' => ['required', 'string', Rule::in(['JKT', 'SBY', MappingAccount::BRANCH_ALL])],
            'jenis' => ['required', 'string', Rule::in(array_keys(MappingAccount::JENIS_LABELS))],
            'kode_internal' => [
                'required',
                'string',
                'max:50',
                Rule::unique('mapping_accounts', 'kode_internal')
                    ->where(fn ($query) => $query->where('branch', $request->input('branch'))),
            ],
            'kode_external' => 'required|string|max:50',
            'nama' => 'nullable|string|max:255',
        ], $this->validationMessages());

        // Kolom DB `nama` NOT NULL; field opsional disimpan sebagai string kosong.
        $validated['nama'] = trim((string) ($validated['nama'] ?? ''));

        try {
            MappingAccount::create($validated);
        } catch (UniqueConstraintViolationException $e) {
            return back()
                ->withInput()
                ->withErrors(['kode_internal' => $this->duplicateMessage()]);
        }

        return redirect()->route('mapping-accounts.index')
            ->with('success', 'Akun berhasil disimpan.');
    }

    public function edit($id)
    {
        $account = MappingAccount::findOrFail($id);
        $branches = ['JKT', 'SBY', 'ALL'];
        $jenis = [
            'BANK' => 'Rekening Bank',
            'DISCOUNT' => 'Diskon XML',
            'PPN' => 'Diskon PPN',
            'OTHER' => 'Lain-lain',
        ];

        return view('mapping-accounts.edit', compact('account', 'branches', 'jenis'));
    }

    public function update(Request $request, $id)
    {
        $account = MappingAccount::findOrFail($id);
        $validated = $request->validate([
            'branch' => ['required', 'string', Rule::in(['JKT', 'SBY', MappingAccount::BRANCH_ALL])],
            'jenis' => ['required', 'string', Rule::in(array_keys(MappingAccount::JENIS_LABELS))],
            'kode_internal' => [
                'required',
                'string',
                'max:50',
                Rule::unique('mapping_accounts', 'kode_internal')
                    ->where(fn ($query) => $query->where('branch', $request->input('branch')))
                    ->ignore($account->id),
            ],
            'kode_external' => 'required|string|max:50',
            'nama' => 'nullable|string|max:255',
        ], $this->validationMessages());

        $validated['nama'] = trim((string) ($validated['nama'] ?? ''));

        try {
            $account->update($validated);
        } catch (UniqueConstraintViolationException $e) {
            return back()
                ->withInput()
                ->withErrors(['kode_internal' => $this->duplicateMessage()]);
        }

        return redirect()->route('mapping-accounts.index')
            ->with('success', 'Akun berhasil diperbarui.');
    }

    /**
     * @return array<string, string>
     */
    private function validationMessages(): array
    {
        return [
            'branch.in' => 'Cabang harus JKT, SBY, atau ALL.',
            'jenis.in' => 'Jenis akun tidak dikenal.',
            'kode_internal.unique' => $this->duplicateMessage(),
        ];
    }

    private function duplicateMessage(): string
    {
        return 'Kode akun ini sudah terdaftar untuk cabang tersebut. Gunakan Edit pada baris yang sudah ada.';
    }

    public function destroy($id)
    {
        $account = MappingAccount::findOrFail($id);
        $account->delete();

        return redirect()->route('mapping-accounts.index')
            ->with('success', 'Akun berhasil dihapus.');
    }
}