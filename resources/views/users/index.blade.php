<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('shared.favicon')
    <title>Usuários · FlowCore BPM</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flowcore-page">
    <div class="fc-list-page">
        <header class="fc-header">
            <a class="fc-brand" href="{{ route('master.processes.index') }}">@include('shared.brand-logo')</a>
            <div class="fc-process-name"><span class="fc-eyebrow">ÁREA MASTER</span><h1>Usuários</h1></div>
            <div class="fc-header-actions">
                @include('shared.master-navigation')
            </div>
        </header>
        <main class="fc-list-content">
            <section class="fc-list-heading">
                <div><span class="fc-eyebrow">CONTAS E PERFIS</span><h2>Cadastro de usuários</h2><p>Crie contas e defina o perfil inicial. O acesso a processos é concedido separadamente.</p></div>
            </section>
            @if (session('status')) <div class="fc-flash-success" role="status">{{ session('status') }}</div> @endif
            @if ($errors->has('user')) <div class="fc-login-error" role="alert">{{ $errors->first('user') }}</div> @endif
            @if ($errors->any() && ! $errors->has('user')) <div class="fc-login-error" role="alert">{{ $errors->first() }}</div> @endif
            <section class="fc-create-card">
                <h3>Novo usuário</h3>
                <form method="POST" action="{{ route('master.users.store') }}" class="fc-user-create-form">
                    @csrf
                    <div class="fc-form-field"><label for="name">Nome</label><input id="name" name="name" value="{{ old('name') }}" maxlength="255" required>@error('name')<small class="fc-form-error">{{ $message }}</small>@enderror</div>
                    <div class="fc-form-field"><label for="email">E-mail</label><input id="email" name="email" type="email" value="{{ old('email') }}" maxlength="255" required>@error('email')<small class="fc-form-error">{{ $message }}</small>@enderror</div>
                    <div class="fc-form-field"><label for="role">Perfil</label><select id="role" name="role" required>@foreach ($roles as $role)<option value="{{ $role->value }}" @selected(old('role', 'user') === $role->value)>{{ $role->label() }}</option>@endforeach</select>@error('role')<small class="fc-form-error">{{ $message }}</small>@enderror</div>
                    <div class="fc-form-field"><label for="password">Senha inicial <span>(mínimo de 8 caracteres)</span></label><input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required>@error('password')<small class="fc-form-error">{{ $message }}</small>@enderror</div>
                    <div class="fc-form-field"><label for="password_confirmation">Confirme a senha inicial</label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required></div>
                    <label class="fc-password-policy-check"><input type="checkbox" name="must_change_password" value="1" @checked(old('must_change_password', true))><span><strong>Exigir alteração da senha no próximo login</strong><small>Recomendado para senhas iniciais ou temporárias.</small></span></label>
                    <button class="fc-button fc-button-primary" type="submit">Criar conta</button>
                </form>
            </section>
            <section class="fc-process-list">
                <div class="fc-list-title"><h3>Contas cadastradas</h3><span>{{ number_format($users->total(), 0, ',', '.') }}</span></div>
                <form method="GET" action="{{ route('master.users.index') }}" class="fc-user-search" aria-label="Buscar contas">
                    <label class="fc-user-search-field"><span>Buscar por nome ou e-mail</span><input type="search" name="search" value="{{ $search }}" maxlength="255" placeholder="Digite o nome ou o e-mail" autocomplete="off"></label>
                    <div class="fc-user-search-actions">
                        <button class="fc-button fc-button-primary" type="submit">Buscar</button>
                        @if ($search !== '') <a class="fc-user-search-clear" href="{{ route('master.users.index') }}">Limpar</a> @endif
                    </div>
                </form>
                @if ($users->isEmpty())
                    <div class="fc-empty-state"><strong>Nenhuma conta encontrada</strong><span>Tente outro nome ou endereço de e-mail.</span></div>
                @else
                @foreach ($users as $user)
                    <details class="fc-user-card" {{ $errors->any() && old('_user_id') == $user->id ? 'open' : '' }}>
                        <summary class="fc-user-summary">
                            <span class="fc-user-identity"><strong>{{ $user->name }}{{ $user->is(auth()->user()) ? ' · Você' : '' }}</strong><small>{{ $user->email }} · {{ $user->role_label }}</small></span>
                            <span class="fc-user-summary-actions"><span class="fc-status-pill {{ $user->is_active ? 'is-published' : '' }}">{{ $user->is_active ? 'Ativo' : 'Desativado' }}</span>@unless ($user->is(auth()->user()))<span class="fc-user-edit-label">Editar cadastro</span>@endunless</span>
                        </summary>
                        @if ($user->is(auth()->user()))
                            <div class="fc-user-self-note">Para alterar sua senha, use a página <a href="{{ route('profile.edit') }}">Meu perfil</a>. A edição do próprio cadastro por esta tela fica bloqueada para proteger a conta Master.</div>
                        @else
                            <form method="POST" action="{{ route('master.users.update', $user) }}" class="fc-user-edit-form">
                                @csrf @method('PUT')
                                <input type="hidden" name="_user_id" value="{{ $user->id }}">
                                <div class="fc-form-field"><label for="user-name-{{ $user->id }}">Nome</label><input id="user-name-{{ $user->id }}" name="name" value="{{ old('_user_id') == $user->id ? old('name', $user->name) : $user->name }}" maxlength="255" required></div>
                                <div class="fc-form-field"><label for="user-email-{{ $user->id }}">E-mail</label><input id="user-email-{{ $user->id }}" name="email" type="email" value="{{ old('_user_id') == $user->id ? old('email', $user->email) : $user->email }}" maxlength="255" required></div>
                                <div class="fc-form-field"><label for="user-role-{{ $user->id }}">Perfil</label><select id="user-role-{{ $user->id }}" name="role" required>@foreach ($roles as $role)<option value="{{ $role->value }}" @selected((old('_user_id') == $user->id ? old('role', $user->role) : $user->role) === $role->value)>{{ $role->label() }}</option>@endforeach</select></div>
                                <div class="fc-form-field"><label for="user-active-{{ $user->id }}">Acesso</label><select id="user-active-{{ $user->id }}" name="is_active" required><option value="1" @selected((string) (old('_user_id') == $user->id ? old('is_active', (int) $user->is_active) : (int) $user->is_active) === '1')>Ativo</option><option value="0" @selected((string) (old('_user_id') == $user->id ? old('is_active', (int) $user->is_active) : (int) $user->is_active) === '0')>Desativado</option></select></div>
                                <div class="fc-form-field"><label for="user-password-{{ $user->id }}">Nova senha <span>opcional; mínimo de 8 caracteres</span></label><input id="user-password-{{ $user->id }}" name="password" type="password" autocomplete="new-password" minlength="8"></div>
                                <div class="fc-form-field"><label for="user-password-confirmation-{{ $user->id }}">Confirme a nova senha</label><input id="user-password-confirmation-{{ $user->id }}" name="password_confirmation" type="password" autocomplete="new-password" minlength="8"></div>
                                <label class="fc-password-policy-check"><input type="hidden" name="must_change_password" value="0"><input type="checkbox" name="must_change_password" value="1" @checked(old('_user_id') == $user->id ? old('must_change_password', true) : true)><span><strong>Exigir alteração da senha no próximo login</strong><small>Aplicado quando uma nova senha for informada acima.</small></span></label>
                                <small class="fc-password-policy-hint">Use maiúscula, minúscula, número e caractere especial. Ao redefinir por aqui, o usuário será solicitado a trocar a senha no próximo login.</small>
                                <div class="fc-user-edit-actions"><button class="fc-button fc-button-primary" type="submit">Salvar alterações</button></div>
                            </form>
                        @endif
                    </details>
                @endforeach
                    @if ($users->hasPages())
                        <div class="fc-user-pagination-wrap">{{ $users->onEachSide(1)->links('users.pagination') }}</div>
                    @endif
                @endif
            </section>
        </main>
    </div>
</body>
</html>
