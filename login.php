<?php
// Inicia a sessão para gerenciar o estado do login
session_start();

// Inclui a conexão com o banco de dados
require 'conexao.php';

$mensagem = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login_user = trim($_POST['login_user'] ?? ''); // Pode ser matrícula ou email
    $senha = $_POST['senha'] ?? '';
    
    if (empty($login_user) || empty($senha)) {
        $mensagem = 'Por favor, preencha todos os campos.';
    } else {
        try {
            // Busca o usuário pela matrícula OU email
            $stmt = $pdo->prepare('SELECT id, matricula, senha_hash FROM usuarios WHERE matricula = ? OR email = ?');
            $stmt->execute([$login_user, $login_user]);
            $usuario = $stmt->fetch();

            if ($usuario) {
                // Verifica se a senha fornecida corresponde ao hash armazenado
                if (password_verify($senha, $usuario['senha_hash'])) {
                    // Senha válida! Inicia a sessão
                    $_SESSION['usuario_id'] = $usuario['id'];
                    $_SESSION['matricula'] = $usuario['matricula'];
                    
                    // Redireciona para a página principal
                    header('Location: principal.php');
                    exit;
                } else {
                    $mensagem = 'Senha inválida.';
                }
            } else {
                $mensagem = 'Usuário não encontrado.';
            }

        } catch (\PDOException $e) {
            $mensagem = 'Erro ao tentar fazer login: ' . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <title>Login</title>
</head>
<body>
    <h2>Login</h2>
    <?php if ($mensagem): ?>
        <p style="color: red;"><?php echo $mensagem; ?></p>
    <?php endif; ?>
    
    <form method="POST" action="login.php">
        <label for="login_user">Matrícula ou E-mail:</label>
        <input type="text" id="login_user" name="login_user" required><br><br>
        
        <label for="senha">Senha:</label>
        <input type="password" id="senha" name="senha" required><br><br>
        
        <button type="submit">Entrar</button>
    </form>
    
    <p>Não tem conta? <a href="cadastro.php">Cadastre-se aqui</a>.</p>
</body>
</html>