<?php
// Inclui a conexão com o banco de dados
require 'conexao.php';

$mensagem = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $matricula = trim($_POST['matricula'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $senha = $_POST['senha'] ?? '';
    
    // Validação básica
    if (empty($matricula) || empty($email) || empty($senha)) {
        $mensagem = 'Por favor, preencha todos os campos.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $mensagem = 'Formato de e-mail inválido.';
    } elseif (strlen($senha) < 6) {
        $mensagem = 'A senha deve ter pelo menos 6 caracteres.';
    } else {
        // Cria o hash seguro da senha
        // PASSWORD_DEFAULT utiliza o algoritmo bcrypt e é recomendado.
        $senha_hash = password_hash($senha, PASSWORD_DEFAULT);
        
        try {
            // Prepara a consulta para inserção
            $stmt = $pdo->prepare('INSERT INTO usuarios (matricula, email, senha_hash) VALUES (?, ?, ?)');
            
            // Executa a consulta
            $stmt->execute([$matricula, $email, $senha_hash]);
            
            $mensagem = '✅ Cadastro realizado com sucesso! Faça o login.';
        } catch (\PDOException $e) {
            // Verifica se é um erro de duplicidade (matrícula ou email já cadastrado)
            if ($e->getCode() == 23000) {
                $mensagem = 'Matrícula ou E-mail já cadastrado.';
            } else {
                $mensagem = 'Erro ao cadastrar usuário: ' . $e->getMessage();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <title>Cadastro de Usuário</title>
</head>
<body>
    <h2>Cadastrar</h2>
    <?php if ($mensagem): ?>
        <p style="color: red;"><?php echo $mensagem; ?></p>
    <?php endif; ?>
    
    <form method="POST" action="cadastro.php">
        <label for="matricula">Matrícula:</label>
        <input type="text" id="matricula" name="matricula" required><br><br>
        
        <label for="email">E-mail:</label>
        <input type="email" id="email" name="email" required><br><br>
        
        <label for="senha">Senha:</label>
        <input type="password" id="senha" name="senha" required><br><br>
        
        <button type="submit">Cadastrar</button>
    </form>
    
    <p>Já tem conta? <a href="login.php">Faça login aqui</a>.</p>
</body>
</html>