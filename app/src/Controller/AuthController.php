<?php
// Login, logout, recuperação e troca de senha. Sem cadastro público.
declare(strict_types=1);

final class AuthController
{
    public static function loginForm(): void
    {
        if (Auth::usuario()) {
            redirecionar('/');
        }
        View::render('auth/login', ['titulo' => 'Entrar', 'antigos' => Flash::antigos()], 'layout/publico');
    }

    public static function login(): void
    {
        $email = post_texto('email', 190);
        $senha = is_string($_POST['senha'] ?? null) ? mb_substr($_POST['senha'], 0, 200) : '';
        $lembrar = post_bool('lembrar') === 1;
        if ($email === '' || $senha === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Flash::erro('Informe e-mail e senha.');
            Flash::guardarAntigos(['email' => $email]);
            redirecionar('/login');
        }
        $erro = Auth::tentar($email, $senha, $lembrar);
        if ($erro !== null) {
            Flash::erro($erro);
            Flash::guardarAntigos(['email' => $email]);
            redirecionar('/login');
        }
        redirecionar('/');
    }

    public static function sair(): void
    {
        Auth::logout();
        Sessao::iniciar();
        Flash::sucesso('Você saiu do sistema.');
        redirecionar('/login');
    }

    public static function esqueciForm(): void
    {
        View::render('auth/esqueci', ['titulo' => 'Recuperar senha'], 'layout/publico');
    }

    public static function esqueci(): void
    {
        $email = post_texto('email', 190);
        $msgPadrao = 'Se este e-mail estiver cadastrado, você vai receber um link para criar uma nova senha. O link vale por 1 hora.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Flash::erro('Informe um e-mail válido.');
            redirecionar('/esqueci-senha');
        }
        if (LimiteTentativas::excedido('recuperar_senha', 5, 60)) {
            Flash::erro('Muitos pedidos deste dispositivo. Aguarde 1 hora e tente de novo.');
            redirecionar('/esqueci-senha');
        }
        LimiteTentativas::registrar('recuperar_senha');
        $u = UsuarioRepository::buscarPorEmail($email);
        // Responde já (mesma mensagem e mesmo tempo para qualquer e-mail) e envia depois
        Flash::sucesso($msgPadrao);
        session_write_close();
        header('Location: ' . url('/login'), true, 303);
        encerrar_resposta();
        if ($u && (int) $u['ativo'] === 1) {
            $token = SenhaTokenRepository::criar((int) $u['id']);
            $link = url('/redefinir-senha?token=' . $token);
            $texto = "Olá, {$u['nome']}.\n\n"
                . "Recebemos um pedido para criar uma nova senha no CRM Mobi Hauss.\n"
                . "Para continuar, abra o link abaixo (vale por 1 hora e só pode ser usado uma vez):\n\n"
                . "$link\n\n"
                . "Se você não pediu, ignore este e-mail: sua senha atual continua valendo.\n";
            $ok = Mailer::enviar((string) $u['email'], 'Nova senha do CRM Mobi Hauss', $texto);
            if (!$ok) {
                Log::erro('E-mail de recuperação não enviado', ['usuario_id' => (int) $u['id']]);
            }
            Auditoria::registrar('senha_recuperacao_pedida', 'usuarios', (int) $u['id'], [], (int) $u['id']);
        }
        exit;
    }

    public static function redefinirForm(): void
    {
        $token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
        if (!SenhaTokenRepository::buscarValido($token)) {
            Flash::erro('Este link de recuperação é inválido ou expirou. Peça um novo.');
            redirecionar('/esqueci-senha');
        }
        View::render('auth/redefinir', ['titulo' => 'Nova senha', 'token' => $token], 'layout/publico');
    }

    public static function redefinir(): void
    {
        $token = post_texto('token', 64);
        $senha = is_string($_POST['senha'] ?? null) ? $_POST['senha'] : '';
        $confirma = is_string($_POST['senha_confirmacao'] ?? null) ? $_POST['senha_confirmacao'] : '';
        $reg = SenhaTokenRepository::buscarValido($token);
        if (!$reg) {
            Flash::erro('Este link de recuperação é inválido ou expirou. Peça um novo.');
            redirecionar('/esqueci-senha');
        }
        $erro = self::validarNovaSenha($senha, $confirma);
        if ($erro !== null) {
            Flash::erro($erro);
            redirecionar('/redefinir-senha?token=' . $token);
        }
        if (!SenhaTokenRepository::marcarUsado((int) $reg['id'])) {
            Flash::erro('Este link já foi usado. Peça um novo.');
            redirecionar('/esqueci-senha');
        }
        $uid = (int) $reg['usuario_id'];
        UsuarioRepository::trocarSenha($uid, Senha::hash($senha));
        LembrarRepository::apagarDoUsuario($uid);
        Auditoria::registrar('senha_redefinida', 'usuarios', $uid, [], $uid);
        Flash::sucesso('Senha alterada. Entre com a nova senha.');
        redirecionar('/login');
    }

    public static function senhaForm(): void
    {
        View::render('auth/trocar_senha', ['titulo' => 'Trocar senha']);
    }

    public static function trocarSenha(): void
    {
        $u = Auth::usuario();
        $atual = is_string($_POST['senha_atual'] ?? null) ? $_POST['senha_atual'] : '';
        $nova = is_string($_POST['senha'] ?? null) ? $_POST['senha'] : '';
        $confirma = is_string($_POST['senha_confirmacao'] ?? null) ? $_POST['senha_confirmacao'] : '';
        if (LimiteTentativas::excedido('trocar_senha', 5, 15)) {
            Flash::erro('Muitas tentativas erradas da senha atual. Aguarde 15 minutos.');
            redirecionar('/conta/senha');
        }
        if (!password_verify($atual, (string) $u['senha_hash'])) {
            LimiteTentativas::registrar('trocar_senha');
            Flash::erro('A senha atual não confere.');
            redirecionar('/conta/senha');
        }
        $erro = self::validarNovaSenha($nova, $confirma);
        if ($erro === null && hash_equals($atual, $nova)) {
            $erro = 'A nova senha precisa ser diferente da atual.';
        }
        if ($erro !== null) {
            Flash::erro($erro);
            redirecionar('/conta/senha');
        }
        UsuarioRepository::trocarSenha((int) $u['id'], Senha::hash($nova));
        Auth::aposTrocarSenha((int) $u['id']);
        Auditoria::registrar('senha_trocada', 'usuarios', (int) $u['id']);
        Flash::sucesso('Senha alterada com sucesso.');
        redirecionar('/conta/senha');
    }

    private static function validarNovaSenha(string $senha, string $confirma): ?string
    {
        $p = Senha::problemas($senha);
        if ($p) {
            return Senha::mensagem($p);
        }
        if (!hash_equals($senha, $confirma)) {
            return 'A confirmação não é igual à nova senha.';
        }
        return null;
    }
}
