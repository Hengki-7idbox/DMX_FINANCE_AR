<x-layouts.app>
    <x-slot name="header">
        <x-page-header
            title="Users & Access"
            description="Kelola akun, group akses, dan halaman yang boleh dibuka tiap group.">
        </x-page-header>
    </x-slot>

    @if(session('error'))
        <x-alert type="error" class="mb-4">{{ session('error') }}</x-alert>
    @endif
    @if(session('success'))
        <x-alert type="success" class="mb-4">{{ session('success') }}</x-alert>
    @endif
    @if($errors->any())
        <x-alert type="error" class="mb-4">
            <ul class="list-disc pl-4 space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </x-alert>
    @endif

    {{-- Tab --}}
    <div class="mb-4 inline-flex rounded-lg border border-border bg-card p-1">
        <a href="{{ route('users.index', ['tab' => 'users']) }}"
           class="rounded-md px-4 py-2 text-sm font-medium {{ $tab === 'users' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-accent hover:text-foreground' }}">
            User
        </a>
        <a href="{{ route('users.index', ['tab' => 'groups']) }}"
           class="rounded-md px-4 py-2 text-sm font-medium {{ $tab === 'groups' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-accent hover:text-foreground' }}">
            Group
        </a>
        <a href="{{ route('users.index', ['tab' => 'access']) }}"
           class="rounded-md px-4 py-2 text-sm font-medium {{ $tab === 'access' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-accent hover:text-foreground' }}">
            Access
        </a>
    </div>

    @if($tab === 'users')
        {{-- Ringkasan --}}
        <div class="mb-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-card>
                <p class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Total User</p>
                <p class="mt-1 text-2xl font-semibold text-foreground">{{ $stats['total'] }}</p>
            </x-card>
            <x-card>
                <p class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Aktif</p>
                <p class="mt-1 text-2xl font-semibold text-success">{{ $stats['active'] }}</p>
            </x-card>
            <x-card>
                <p class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Nonaktif</p>
                <p class="mt-1 text-2xl font-semibold text-destructive">{{ $stats['inactive'] }}</p>
            </x-card>
            <x-card>
                <p class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Group</p>
                <p class="mt-1 text-2xl font-semibold text-foreground">{{ $stats['groups'] }}</p>
            </x-card>
        </div>

        <x-card>
            <div class="mb-3 flex items-center justify-between">
                <h3 class="text-sm font-semibold text-foreground">Daftar User</h3>
                <x-button type="button" id="btn_add_user" size="sm">
                    <svg class="mr-2 h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    Tambah Akun
                </x-button>
            </div>

            <div class="w-full overflow-auto">
                <table class="w-full caption-bottom text-sm">
                    <thead class="border-b border-border">
                        <tr>
                            <th class="h-10 px-3 text-left font-medium text-muted-foreground">Nama</th>
                            <th class="h-10 px-3 text-left font-medium text-muted-foreground">Login</th>
                            <th class="h-10 px-3 text-left font-medium text-muted-foreground">Group</th>
                            <th class="h-10 px-3 text-left font-medium text-muted-foreground">Status</th>
                            <th class="h-10 px-3 text-right font-medium text-muted-foreground">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($users as $user)
                            <tr class="border-b border-border transition-colors hover:bg-accent/50">
                                <td class="px-3 py-3 font-medium text-foreground">
                                    {{ $user->name }}
                                    @if($user->id === auth()->id())
                                        <span class="ml-1 text-xs text-muted-foreground">(Anda)</span>
                                    @endif
                                </td>
                                <td class="px-3 py-3 text-muted-foreground">{{ $user->email }}</td>
                                <td class="px-3 py-3">
                                    <div class="flex flex-wrap gap-1">
                                        @forelse($user->roles as $group)
                                            <x-badge :type="$group->is_active ? 'info' : 'secondary'">
                                                {{ $group->name }}{{ $group->is_active ? '' : ' (nonaktif)' }}
                                            </x-badge>
                                        @empty
                                            <span class="text-xs text-muted-foreground">Belum ada group</span>
                                        @endforelse
                                    </div>
                                </td>
                                <td class="px-3 py-3">
                                    <x-badge :type="$user->is_active ? 'success' : 'danger'">
                                        {{ $user->is_active ? 'Aktif' : 'Nonaktif' }}
                                    </x-badge>
                                </td>
                                <td class="px-3 py-3">
                                    <div class="flex items-center justify-end gap-1">
                                        <x-button type="button" variant="ghost" size="sm" class="js-edit-user"
                                            data-action="{{ route('users.update', $user) }}"
                                            data-name="{{ $user->name }}"
                                            data-email="{{ $user->email }}"
                                            data-roles="{{ $user->roles->pluck('id')->implode(',') }}"
                                            data-active="{{ $user->is_active ? 1 : 0 }}">
                                            Edit
                                        </x-button>

                                        <x-button type="button" variant="ghost" size="sm" class="js-reset-password"
                                            data-action="{{ route('users.password', $user) }}"
                                            data-name="{{ $user->name }}">
                                            Password
                                        </x-button>

                                        <form method="POST" action="{{ route('users.toggle', $user) }}">
                                            @csrf
                                            @method('PATCH')
                                            <x-button type="submit" variant="ghost" size="sm">
                                                {{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </x-button>
                                        </form>

                                        <form method="POST" action="{{ route('users.destroy', $user) }}"
                                              onsubmit="return confirm('Hapus akun {{ $user->name }}? Tindakan ini tidak bisa dibatalkan.');">
                                            @csrf
                                            @method('DELETE')
                                            <x-button type="submit" variant="ghost" size="sm">
                                                <span class="text-destructive">Hapus</span>
                                            </x-button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-3 py-8 text-center text-muted-foreground">Belum ada user.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                {{ $users->links() }}
            </div>
        </x-card>

        {{-- Modal User (tambah/edit) --}}
        <dialog id="user_modal" class="w-full max-w-2xl rounded-lg border border-border bg-card p-0 text-foreground backdrop:bg-black/50">
            <div class="flex items-center justify-between border-b border-border px-5 py-3">
                <h3 id="user_modal_title" class="text-sm font-semibold text-foreground">Tambah Akun</h3>
                <button type="button" class="text-muted-foreground hover:text-foreground"
                        onclick="document.getElementById('user_modal').close()">&times;</button>
            </div>
            <form id="user_form" method="POST" action="{{ route('users.store') }}" class="space-y-4 px-5 py-4">
                @csrf
                <input type="hidden" name="_method" id="user_method" value="">

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-muted-foreground">Nama</label>
                        <x-input name="name" required placeholder="Contoh: Budi Santoso" />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-muted-foreground">Login (email / username)</label>
                        <x-input name="email" required placeholder="budi / budi@perusahaan.com" />
                    </div>
                </div>

                <div id="user_password_fields">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-medium text-muted-foreground">Password</label>
                            <x-input name="password" type="password" placeholder="Minimal 6 karakter" />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-muted-foreground">Ulangi Password</label>
                            <x-input name="password_confirmation" type="password" placeholder="Ulangi password" />
                        </div>
                    </div>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-muted-foreground">Group (boleh lebih dari satu)</label>
                    <div class="grid max-h-48 gap-2 overflow-auto rounded-lg border border-border bg-background p-3 sm:grid-cols-2">
                        @foreach($groups as $group)
                            <label class="inline-flex items-center gap-2 text-sm text-foreground">
                                <input type="checkbox" name="roles[]" value="{{ $group->id }}" class="user-role-check h-4 w-4 rounded border-border">
                                <span>{{ $group->name }}@if(! $group->is_active)<span class="text-xs text-muted-foreground"> (nonaktif)</span>@endif</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <label class="inline-flex items-center gap-2 text-sm text-foreground">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" id="user_active" name="is_active" value="1" checked class="h-4 w-4 rounded border-border">
                    Akun aktif
                </label>

                <div class="flex justify-end gap-2 border-t border-border pt-3">
                    <x-button type="button" variant="outline" size="sm"
                              onclick="document.getElementById('user_modal').close()">Batal</x-button>
                    <x-button type="submit" size="sm">Simpan</x-button>
                </div>
            </form>
        </dialog>

        {{-- Modal ganti password --}}
        <dialog id="password_modal" class="w-full max-w-md rounded-lg border border-border bg-card p-0 text-foreground backdrop:bg-black/50">
            <div class="flex items-center justify-between border-b border-border px-5 py-3">
                <h3 class="text-sm font-semibold text-foreground">Ganti Password</h3>
                <button type="button" class="text-muted-foreground hover:text-foreground"
                        onclick="document.getElementById('password_modal').close()">&times;</button>
            </div>
            <form id="password_form" method="POST" action="" class="space-y-4 px-5 py-4">
                @csrf
                @method('PATCH')
                <p class="text-sm text-muted-foreground">
                    Ganti password untuk <strong id="password_user_name" class="text-foreground"></strong>.
                </p>
                <div>
                    <label class="mb-1 block text-xs font-medium text-muted-foreground">Password Baru</label>
                    <x-input name="password" type="password" required placeholder="Minimal 6 karakter" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-muted-foreground">Ulangi Password Baru</label>
                    <x-input name="password_confirmation" type="password" required placeholder="Ulangi password" />
                </div>
                <div class="flex justify-end gap-2 border-t border-border pt-3">
                    <x-button type="button" variant="outline" size="sm"
                              onclick="document.getElementById('password_modal').close()">Batal</x-button>
                    <x-button type="submit" size="sm">Simpan Password</x-button>
                </div>
            </form>
        </dialog>
    @endif

    @if($tab === 'groups')
        <x-card>
            <div class="mb-3 flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-semibold text-foreground">Daftar Group</h3>
                    <p class="text-xs text-muted-foreground">Group menentukan halaman yang bisa diakses. Group nonaktif memblokir login anggotanya.</p>
                </div>
                <x-button type="button" id="btn_add_group" size="sm">
                    <svg class="mr-2 h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    Tambah Group
                </x-button>
            </div>

            <div class="w-full overflow-auto">
                <table class="w-full caption-bottom text-sm">
                    <thead class="border-b border-border">
                        <tr>
                            <th class="h-10 px-3 text-left font-medium text-muted-foreground">Nama Group</th>
                            <th class="h-10 px-3 text-left font-medium text-muted-foreground">Deskripsi</th>
                            <th class="h-10 px-3 text-left font-medium text-muted-foreground">User</th>
                            <th class="h-10 px-3 text-left font-medium text-muted-foreground">Halaman</th>
                            <th class="h-10 px-3 text-left font-medium text-muted-foreground">Status</th>
                            <th class="h-10 px-3 text-right font-medium text-muted-foreground">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($groups as $group)
                            <tr class="border-b border-border transition-colors hover:bg-accent/50">
                                <td class="px-3 py-3 font-medium text-foreground">
                                    {{ $group->name }}
                                    @if($group->name === 'super_admin')
                                        <x-badge type="warning" class="ml-1">Sistem</x-badge>
                                    @endif
                                </td>
                                <td class="px-3 py-3 text-muted-foreground">{{ $group->description ?: '-' }}</td>
                                <td class="px-3 py-3 text-muted-foreground">{{ $group->users_count }}</td>
                                <td class="px-3 py-3 text-muted-foreground">
                                    {{ $group->name === 'super_admin' ? 'Semua' : $group->permissions->count() }}
                                </td>
                                <td class="px-3 py-3">
                                    <x-badge :type="$group->is_active ? 'success' : 'danger'">
                                        {{ $group->is_active ? 'Aktif' : 'Nonaktif' }}
                                    </x-badge>
                                </td>
                                <td class="px-3 py-3">
                                    <div class="flex items-center justify-end gap-1">
                                        <x-button type="button" variant="ghost" size="sm" class="js-edit-group"
                                            data-action="{{ route('user-groups.update', $group) }}"
                                            data-name="{{ $group->name }}"
                                            data-description="{{ $group->description }}"
                                            data-active="{{ $group->is_active ? 1 : 0 }}">
                                            Edit
                                        </x-button>

                                        @if($group->name !== 'super_admin')
                                            <form method="POST" action="{{ route('user-groups.toggle', $group) }}">
                                                @csrf
                                                @method('PATCH')
                                                <x-button type="submit" variant="ghost" size="sm">
                                                    {{ $group->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                                </x-button>
                                            </form>

                                            <form method="POST" action="{{ route('user-groups.destroy', $group) }}"
                                                  onsubmit="return confirm('Hapus group {{ $group->name }}?');">
                                                @csrf
                                                @method('DELETE')
                                                <x-button type="submit" variant="ghost" size="sm"
                                                          :disabled="$group->users_count > 0">
                                                    <span class="{{ $group->users_count > 0 ? 'text-muted-foreground' : 'text-destructive' }}">Hapus</span>
                                                </x-button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>

        {{-- Modal Group --}}
        <dialog id="group_modal" class="w-full max-w-lg rounded-lg border border-border bg-card p-0 text-foreground backdrop:bg-black/50">
            <div class="flex items-center justify-between border-b border-border px-5 py-3">
                <h3 id="group_modal_title" class="text-sm font-semibold text-foreground">Tambah Group</h3>
                <button type="button" class="text-muted-foreground hover:text-foreground"
                        onclick="document.getElementById('group_modal').close()">&times;</button>
            </div>
            <form id="group_form" method="POST" action="{{ route('user-groups.store') }}" class="space-y-4 px-5 py-4">
                @csrf
                <input type="hidden" name="_method" id="group_method" value="">
                <div>
                    <label class="mb-1 block text-xs font-medium text-muted-foreground">Nama Group</label>
                    <x-input name="name" required placeholder="Contoh: Surabaya" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-muted-foreground">Deskripsi</label>
                    <x-input name="description" placeholder="Opsional" />
                </div>
                <label class="inline-flex items-center gap-2 text-sm text-foreground">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" id="group_active" name="is_active" value="1" checked class="h-4 w-4 rounded border-border">
                    Group aktif
                </label>
                <div class="flex justify-end gap-2 border-t border-border pt-3">
                    <x-button type="button" variant="outline" size="sm"
                              onclick="document.getElementById('group_modal').close()">Batal</x-button>
                    <x-button type="submit" size="sm">Simpan</x-button>
                </div>
            </form>
        </dialog>
    @endif

    @if($tab === 'access')
        {{-- Pilih group --}}
        <div class="mb-4 rounded-lg border border-border bg-card p-3">
            <div class="flex flex-wrap items-center gap-2">
                <span class="mr-1 text-xs font-semibold uppercase tracking-wide text-muted-foreground">Group</span>
                @foreach($groups as $group)
                    <a href="{{ route('users.index', ['tab' => 'access', 'group' => $group->id]) }}"
                       class="inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-sm transition-colors {{ $selectedGroup && $selectedGroup->id === $group->id ? 'border-primary bg-primary text-primary-foreground' : 'border-border text-muted-foreground hover:bg-accent hover:text-foreground' }}">
                        <span>{{ $group->name }}</span>
                        @if(! $group->is_active)
                            <span class="rounded-full bg-destructive/15 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-destructive">nonaktif</span>
                        @endif
                        <span class="text-xs {{ $selectedGroup && $selectedGroup->id === $group->id ? 'text-primary-foreground/80' : 'text-muted-foreground' }}">
                            {{ $group->name === 'super_admin' ? 'Semua' : $group->permissions->count() }}
                        </span>
                    </a>
                @endforeach
            </div>
        </div>

        {{-- Checklist halaman --}}
        <x-card>
            @if($selectedGroup)
                <div class="mb-3">
                    <h3 class="text-sm font-semibold text-foreground">Akses Halaman — {{ $selectedGroup->name }}</h3>
                    <p class="text-xs text-muted-foreground">
                        Centang halaman yang boleh dibuka oleh group ini. Perubahan berlaku setelah disimpan.
                    </p>
                </div>

                @if($selectedGroup->name === 'super_admin')
                    <x-alert type="warning" class="mb-3">
                        Group <strong>super_admin</strong> selalu memiliki akses penuh dan tidak bisa dibatasi.
                    </x-alert>
                @endif

                <form method="POST" action="{{ route('users.access.update', $selectedGroup) }}">
                    @csrf
                    @method('PUT')

                    <div class="space-y-4">
                        @foreach($sections as $sectionKey => $section)
                            <div class="rounded-lg border border-border">
                                <div class="flex items-center justify-between border-b border-border bg-accent/30 px-3 py-2">
                                    <span class="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{{ $section['label'] }}</span>
                                    @if($selectedGroup->name !== 'super_admin')
                                        <button type="button" class="js-check-all text-xs font-medium text-primary"
                                                data-section="{{ $sectionKey }}">Pilih semua</button>
                                    @endif
                                </div>
                                <div class="grid gap-2 p-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                                    @foreach($section['pages'] as $key => $label)
                                        <label class="inline-flex items-start gap-2 text-sm text-foreground">
                                            <input type="checkbox"
                                                   name="permissions[]"
                                                   value="{{ \App\Support\PageRegistry::permissionFor($key) }}"
                                                   data-section="{{ $sectionKey }}"
                                                   class="access-check mt-0.5 h-4 w-4 rounded border-border"
                                                   @checked(in_array(\App\Support\PageRegistry::permissionFor($key), $selectedPermissions, true))
                                                   @disabled($selectedGroup->name === 'super_admin')>
                                            <span>{{ $label }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @if($selectedGroup->name !== 'super_admin')
                        <div class="mt-4 flex justify-end">
                            <x-button type="submit">Simpan Akses</x-button>
                        </div>
                    @endif
                </form>
            @else
                <p class="py-8 text-center text-muted-foreground">Belum ada group. Buat group terlebih dahulu di tab Group.</p>
            @endif
        </x-card>
    @endif

    @push('scripts')
    <script>
        (function () {
            var modal = function (id) { return document.getElementById(id); };

            // ---------- User: tambah ----------
            var addUserBtn = document.getElementById('btn_add_user');
            if (addUserBtn) {
                addUserBtn.addEventListener('click', function () {
                    var form = document.getElementById('user_form');
                    form.reset();
                    form.action = @json(route('users.store'));
                    document.getElementById('user_method').value = '';
                    document.getElementById('user_modal_title').textContent = 'Tambah Akun';
                    document.querySelectorAll('.user-role-check').forEach(function (cb) { cb.checked = false; });
                    document.getElementById('user_active').checked = true;
                    var pf = document.getElementById('user_password_fields');
                    pf.classList.remove('hidden');
                    pf.querySelectorAll('input').forEach(function (i) { i.required = true; });
                    modal('user_modal').showModal();
                });
            }

            // ---------- User: edit ----------
            document.querySelectorAll('.js-edit-user').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var d = this.dataset;
                    var form = document.getElementById('user_form');
                    form.reset();
                    form.action = d.action;
                    document.getElementById('user_method').value = 'PUT';
                    document.getElementById('user_modal_title').textContent = 'Edit Akun';
                    form.querySelector('[name="name"]').value = d.name;
                    form.querySelector('[name="email"]').value = d.email;

                    var ids = (d.roles || '').split(',').filter(Boolean).map(Number);
                    document.querySelectorAll('.user-role-check').forEach(function (cb) {
                        cb.checked = ids.indexOf(Number(cb.value)) !== -1;
                    });

                    document.getElementById('user_active').checked = d.active === '1';

                    var pf = document.getElementById('user_password_fields');
                    pf.classList.add('hidden');
                    pf.querySelectorAll('input').forEach(function (i) { i.required = false; i.value = ''; });

                    modal('user_modal').showModal();
                });
            });

            // ---------- Password ----------
            document.querySelectorAll('.js-reset-password').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var d = this.dataset;
                    var form = document.getElementById('password_form');
                    form.reset();
                    form.action = d.action;
                    document.getElementById('password_user_name').textContent = d.name;
                    modal('password_modal').showModal();
                });
            });

            // ---------- Group: tambah ----------
            var addGroupBtn = document.getElementById('btn_add_group');
            if (addGroupBtn) {
                addGroupBtn.addEventListener('click', function () {
                    var form = document.getElementById('group_form');
                    form.reset();
                    form.action = @json(route('user-groups.store'));
                    document.getElementById('group_method').value = '';
                    document.getElementById('group_modal_title').textContent = 'Tambah Group';
                    document.getElementById('group_active').checked = true;
                    modal('group_modal').showModal();
                });
            }

            // ---------- Group: edit ----------
            document.querySelectorAll('.js-edit-group').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var d = this.dataset;
                    var form = document.getElementById('group_form');
                    form.reset();
                    form.action = d.action;
                    document.getElementById('group_method').value = 'PUT';
                    document.getElementById('group_modal_title').textContent = 'Edit Group';
                    form.querySelector('[name="name"]').value = d.name;
                    form.querySelector('[name="description"]').value = d.description || '';
                    document.getElementById('group_active').checked = d.active === '1';
                    modal('group_modal').showModal();
                });
            });

            // ---------- Access: pilih semua per section ----------
            document.querySelectorAll('.js-check-all').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var section = this.dataset.section;
                    var boxes = Array.prototype.slice.call(
                        document.querySelectorAll('.access-check[data-section="' + section + '"]')
                    ).filter(function (b) { return !b.disabled; });

                    var allChecked = boxes.length > 0 && boxes.every(function (b) { return b.checked; });
                    boxes.forEach(function (b) { b.checked = !allChecked; });
                    this.textContent = allChecked ? 'Pilih semua' : 'Kosongkan';
                });
            });
        })();
    </script>
    @endpush
</x-layouts.app>
