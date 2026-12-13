<?php
// Autenticação: login, logout, "lembrar de mim" e bloqueio por tentativas.
declare(strict_types=1);

final class Auth
{
    public const MAX_TENTATIVAS = 5;
    public const MINUTOS_BLOQUEIO = 15;
    private const COOKIE_LEMBRAR = 'crm_lembrar';
    private const DIAS_LEMBRAR = 30;

    private static ?array $usuario = null;
    private static bool $carregado = false;

    /** Usuário logado (ou null). Tenta o cookie "lembrar de mim" se não houver sessão. */
    public static function usuario(): ?array
    {
        if (self::$carregado) {
            return self::$usuario;
        }
        self::$carregado = true;
        $id = (int) ($_SESSION['usuario_id'] ?? 0);
        if ($id > 0) {
            $u = UsuarioRepository::buscar($id);
            if ($u && (int) $u['ativo'] === 1 && self::versaoSenhaConfere($u)) {
                self::$usuario = $u;
                return $u;
            }
            self::logout();
            Sessao::iniciar(); // sessão nova para o token CSRF e as mensagens do login
            return null;
        }
        self::$usuario = self::entrarPeloCookie();
        return self::$usuario;
    }

    public static function id(): ?int
    {
        $u = self::$carregado ? self::$usuario : self::usuario();
        return $u ? (int) $u['id'] : null;
    }

    public static function perfil(): ?string
    {
        $u = self::usuario();
        return $u ? (string) $u['perfil'] : null;
    }

    public static function exigirLogin(): void
    {
        if (!self::usuario()) {
            if (Requisicao::querJson()) {
                Resposta::json(['ok' => false, 'erro' => 'Sessão encerrada. Entre de novo.'], 401);
            }
            redirecionar('/login');
        }
        AcessoMontador::filtrar(); // Lote 4 (4.3): perfil montador só nas rotas da montagem do dia
    }

    /**
     * Tenta o login. Devolve null em caso de sucesso ou a mensagem de erro.
     * A mensagem é genérica para não revelar se o e-mail existe.
     */
    public static function tentar(string $email, string $senha, bool $lembrar): ?string
    {
        // Mesma mensagem para e-mail inexistente, senha errada e conta bloqueada: nenhuma delas revela se o e-mail
        // existe. Por isso ela já avisa do bloqueio (a pessoa bloqueada sabe por que a senha certa não entra).
        $erroGenerico = 'E-mail ou senha incorretos. Depois de ' . self::MAX_TENTATIVAS . ' tentativas erradas, o acesso fica bloqueado por '
            . self::MINUTOS_BLOQUEIO . ' minutos, mesmo com a senha certa. Se não lembrar a senha, use "Esqueci minha senha".';
        // Registra antes de contar, para requisições em paralelo não furarem o limite
        LimiteTentativas::registrar('login');
        if (LimiteTentativas::excedido('login', 21, 15)) {
            return 'Muitas tentativas deste dispositivo. Aguarde 15 minutos e tente de novo.';
        }
        $u = UsuarioRepository::buscarPorEmail($email);
        if (!$u) {
            // Mesmo custo de tempo de um usuário existente (evita descobrir e-mails pelo tempo)
            password_hash($senha, PASSWORD_DEFAULT);
            return $erroGenerico;
        }
        if ($u['bloqueado_ate'] !== null && strtotime($u['bloqueado_ate'] . ' UTC') > time()) {
            password_verify($senha, (string) $u['senha_hash']); // mesmo custo de tempo das outras respostas
            return $erroGenerico;
        }
        if (!password_verify($senha, (string) $u['senha_hash']) || (int) $u['ativo'] !== 1) {
            $bloqueou = UsuarioRepository::registrarFalha((int) $u['id'], self::MAX_TENTATIVAS, self::MINUTOS_BLOQUEIO);
            if ($bloqueou) {
                Auditoria::registrar('login_bloqueado', 'usuarios', (int) $u['id'], [], (int) $u['id']);
            }
            return $erroGenerico;
        }
        if (password_needs_rehash((string) $u['senha_hash'], PASSWORD_DEFAULT)) {
            UsuarioRepository::trocarSenha((int) $u['id'], Senha::hash($senha));
            $u = UsuarioRepository::buscar((int) $u['id']);
        }
        LimiteTentativas::limpar('login');
        self::iniciarSessao($u);
        if ($lembrar) {
            self::criarCookieLembrar((int) $u['id']);
        }
        Auditoria::registrar('login', 'usuarios', (int) $u['id'], [], (int) $u['id']);
        return null;
    }

    public static function logout(): void
    {
        $id = (int) ($_SESSION['usuario_id'] ?? 0);
        self::apagarCookieLembrar();
        if ($id > 0) {
            Auditoria::registrar('logout', 'usuarios', $id, [], $id);
        }
        Sessao::destruir();
        self::$usuario = null;
        self::$carregado = true;
    }

    /** Após trocar a senha: encerra os "lembrar de mim" e renova a sessão atual. */
    public static function aposTrocarSenha(int $usuarioId): void
    {
        LembrarRepository::apagarDoUsuario($usuarioId);
        $u = UsuarioRepository::buscar($usuarioId);
        if ($u && (int) ($_SESSION['usuario_id'] ?? 0) === $usuarioId) {
            Sessao::regenerar();
            $_SESSION['senha_versao'] = self::versaoSenha($u);
        }
    }

    private static function iniciarSessao(array $u): void
    {
        Sessao::regenerar();
        unset($_SESSION['_csrf']); // token CSRF novo a cada login
        $_SESSION['usuario_id'] = (int) $u['id'];
        $_SESSION['senha_versao'] = self::versaoSenha($u);
        UsuarioRepository::registrarLogin((int) $u['id']);
        self::$usuario = UsuarioRepository::buscar((int) $u['id']);
        self::$carregado = true;
    }

    /** Impressão curta do hash da senha: trocar a senha derruba sessões antigas. */
    private static function versaoSenha(array $u): string
    {
        return substr(hash('sha256', (string) $u['senha_hash']), 0, 16);
    }

    private static function versaoSenhaConfere(array $u): bool
    {
        $v = $_SESSION['senha_versao'] ?? '';
        return is_string($v) && hash_equals(self::versaoSenha($u), $v);
    }

    private static function criarCookieLembrar(int $usuarioId): void
    {
        $seletor = bin2hex(random_bytes(12));
        $validador = bin2hex(random_bytes(32));
        $expira = time() + self::DIAS_LEMBRAR * 86400;
        LembrarRepository::criar($usuarioId, $seletor, hash('sha256', $validador), gmdate('Y-m-d H:i:s', $expira));
        setcookie(self::COOKIE_LEMBRAR, $seletor . ':' . $validador, [
            'expires' => $expira,
            'path' => Sessao::caminhoCookie(),
            'secure' => cookie_seguro(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private static function entrarPeloCookie(): ?array
    {
        $c = $_COOKIE[self::COOKIE_LEMBRAR] ?? '';
        if (!is_string($c) || !preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $c, $m)) {
            return null;
        }
        $reg = LembrarRepository::buscarValido($m[1]);
        if (!$reg || !hash_equals((string) $reg['validador_hash'], hash('sha256', $m[2]))) {
            if ($reg) {
                // Validador errado com seletor certo: possível roubo do cookie, apaga tudo do usuário
                LembrarRepository::apagarDoUsuario((int) $reg['usuario_id']);
                Log::aviso('Cookie lembrar inválido', ['usuario_id' => (int) $reg['usuario_id']]);
            }
            self::apagarCookieLembrar();
            return null;
        }
        $u = UsuarioRepository::buscar((int) $reg['usuario_id']);
        LembrarRepository::apagar((int) $reg['id']);
        if (!$u || (int) $u['ativo'] !== 1) {
            self::apagarCookieLembrar();
            return null;
        }
        self::iniciarSessao($u);
        self::criarCookieLembrar((int) $u['id']); // gira o token a cada uso
        return self::$usuario;
    }

    private static function apagarCookieLembrar(): void
    {
        $c = $_COOKIE[self::COOKIE_LEMBRAR] ?? '';
        if (is_string($c) && preg_match('/^([a-f0-9]{24}):/', $c, $m)) {
            try {
                LembrarRepository::apagarPorSeletor($m[1]);
            } catch (Throwable) {
            }
        }
        if (!headers_sent()) {
            setcookie(self::COOKIE_LEMBRAR, '', [
                'expires' => time() - 3600,
                'path' => Sessao::caminhoCookie(),
                'secure' => cookie_seguro(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        unset($_COOKIE[self::COOKIE_LEMBRAR]);
    }
}
