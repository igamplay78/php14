<?php
session_start();
require 'conexao.php';

// Verifica se o usuário está logado
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

$usuario_id = $_SESSION['usuario_id'];
$mensagem = '';
$filtro_semestre = $_POST['filtro_semestre'] ?? 'todos'; // Valor padrão: 'todos'

/**
 * Função REVISADA para processar o histórico usando EXPLODE no delimitador TAB (\t).
 * Assume 9 colunas no formato: 
 * (0)Semestre/Ano | (1)Período | (2)ID Turma | (3)Cód. Completo | (4)Nome | (5)CH | (6)Nota | (7)Freq | (8)Situação
 */
function processar_historico_suap($conteudo_bruto) {
    $semestres_concluidos = [];
    $disciplinas = [];
    $situacao_resumo = 'Em andamento';
    
    $linhas = explode("\n", $conteudo_bruto);
    
    foreach ($linhas as $linha) {
        $linha = trim($linha);
        if (empty($linha)) continue;

        // Divide a linha usando o TAB (\t) como delimitador
        $campos = explode("\t", $linha);

        // O histórico SUAP tem 9 colunas. Verificamos se há pelo menos 9 campos.
        if (count($campos) < 9) {
            // Lógica para tratar linhas futuras incompletas (com menos de 9 campos)
            if (count($campos) >= 5 && $campos[0] == '-') {
                $disciplinas[] = [
                    'codigo' => trim($campos[3] ?? ''),
                    'nome' => trim($campos[4] ?? ''),
                    'semestre' => '-',
                    'carga_horaria' => (int)str_replace(',', '.', trim($campos[5] ?? '0')),
                    'nota' => '-', 
                    'frequencia' => '-',
                    'situacao' => 'Prevista',
                ];
            }
            continue; 
        }

        // Mapeia os campos pela posição (0 a 8)
        $semestre = trim($campos[0]);
        $codigo_completo = trim($campos[3]);
        $nome = trim($campos[4]);
        $situacao = trim($campos[8]);
        
        if (empty($codigo_completo) || empty($nome) || $situacao == 'Trancado') {
            continue;
        }

        $disciplinas[] = [
            'codigo' => $codigo_completo,
            'nome' => $nome,
            'semestre' => $semestre,
            'carga_horaria' => (int)str_replace(',', '.', trim($campos[5])),
            'nota' => trim($campos[6]), 
            'frequencia' => trim($campos[7]),
            'situacao' => $situacao,
        ];
        
        if ($semestre != '-' && $situacao == 'Aprovado') {
            $semestres_concluidos[$semestre] = true;
        }
    }
    
    $lista_concluidos = array_keys($semestres_concluidos);
    sort($lista_concluidos); 
    
    if (!empty($lista_concluidos)) {
        $situacao_resumo = 'Em andamento (Último semestre concluído: ' . end($lista_concluidos) . ')';
    } else {
        $situacao_resumo = 'Sem disciplinas aprovadas.';
    }
    
    return [
        'semestres_concluidos' => $lista_concluidos,
        'disciplinas' => $disciplinas,
        'situacao_resumo' => $situacao_resumo,
    ];
}


// Lógica para upload do histórico (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['historico_bruto'])) {
    $conteudo_bruto = trim($_POST['historico_bruto']);
    
    if (empty($conteudo_bruto)) {
        $mensagem = 'Por favor, cole o histórico antes de enviar.';
    } else {
        try {
            $dados_processados = processar_historico_suap($conteudo_bruto);
            $semestres_concluidos_str = implode(', ', $dados_processados['semestres_concluidos']);

            // 2. Salva o histórico resumo (tabela historicos)
            $stmt = $pdo->prepare('INSERT INTO historicos (usuario_id, conteudo_bruto, semestre_concluido, situacao) VALUES (?, ?, ?, ?)');
            $stmt->execute([$usuario_id, $conteudo_bruto, $semestres_concluidos_str, $dados_processados['situacao_resumo']]);
            $historico_id = $pdo->lastInsertId();

            // 3. Salva as disciplinas detalhadas (tabela disciplinas)
            $stmt_disc = $pdo->prepare('INSERT INTO disciplinas (historico_id, codigo_disciplina, nome_disciplina, semestre, situacao_disciplina, carga_horaria, nota_disciplina, frequencia_disciplina) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            
            foreach ($dados_processados['disciplinas'] as $disc) {
                $stmt_disc->execute([
                    $historico_id, 
                    $disc['codigo'], 
                    $disc['nome'], 
                    $disc['semestre'], 
                    $disc['situacao'], 
                    $disc['carga_horaria'],
                    $disc['nota'],        
                    $disc['frequencia']   
                ]);
            }

            $mensagem = '✅ Histórico processado e salvo com sucesso!';

        } catch (\PDOException $e) {
            $mensagem = 'Erro ao salvar o histórico no banco de dados. Verifique suas colunas: ' . $e->getMessage();
        }
    }
}

// Lógica para carregar o histórico mais recente e aplicar o filtro
try {
    $stmt = $pdo->prepare('SELECT * FROM historicos WHERE usuario_id = ? ORDER BY data_upload DESC LIMIT 1');
    $stmt->execute([$usuario_id]);
    $historico_recente = $stmt->fetch();

    $disciplinas_recentes = [];
    $semestres_disponiveis = []; // Para popular o filtro

    if ($historico_recente) {
        $historico_id = $historico_recente['id'];
        
        // 1. Determinar a cláusula WHERE para o filtro
        $where_filtro = '';
        $params_filtro = [$historico_id];

        if ($filtro_semestre !== 'todos') {
            $where_filtro = ' AND semestre = ?';
            $params_filtro[] = $filtro_semestre;
        }

        // 2. Carregar disciplinas filtradas
        $sql_disciplinas = "SELECT * FROM disciplinas WHERE historico_id = ? {$where_filtro} ORDER BY semestre, codigo_disciplina";
        $stmt_disc = $pdo->prepare($sql_disciplinas);
        $stmt_disc->execute($params_filtro);
        $disciplinas_recentes = $stmt_disc->fetchAll();

        // 3. Carregar todos os semestres únicos para o filtro dropdown
        $stmt_semestres = $pdo->prepare("SELECT DISTINCT semestre FROM disciplinas WHERE historico_id = ? AND semestre != '-' ORDER BY semestre");
        $stmt_semestres->execute([$historico_id]);
        $semestres_disponiveis = $stmt_semestres->fetchAll(PDO::FETCH_COLUMN);
    }
} catch (\PDOException $e) {
    $mensagem_historico = 'Erro ao carregar o histórico: ' . $e->getMessage();
    $historico_recente = null;
    $disciplinas_recentes = [];
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <title>Principal - Histórico SUAP</title>
    <style>
        body { font-family: Arial, sans-serif; }
        .aprovado { color: green; font-weight: bold; }
        .reprovado { color: red; }
        .cancelado { color: orange; }
        .cursando { color: blue; }
        .prevista { color: purple; }
        .indefinido { color: gray; }
        table { border-collapse: collapse; width: 100%; margin-top: 20px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; }
        .filtro-container { margin-bottom: 20px; }
    </style>
</head>
<body>
    <h2>Bem-vindo, <?php echo htmlspecialchars($_SESSION['matricula']); ?>!</h2>
    <p><a href="logout.php">Sair</a></p>
    
    <?php if ($mensagem): ?>
        <p style="color: blue;"><?php echo $mensagem; ?></p>
    <?php endif; ?>

    <hr>
    
    ### 📋 Colar Histórico SUAP
    <form method="POST" action="principal.php">
        <label for="historico_bruto">Copie e cole o conteúdo do seu Histórico Escolar do SUAP. Use **TABULAÇÃO (`\t`)** entre as colunas:</label><br>
        <textarea id="historico_bruto" name="historico_bruto" rows="10" cols="80" placeholder="Cole todo o texto copiado aqui..." required></textarea><br><br>
        <button type="submit">Processar e Salvar Histórico</button>
    </form>

    <hr>

    ### 📊 Seu Progresso Acadêmico

    <?php if (isset($mensagem_historico)): ?>
        <p style="color: red;"><?php echo $mensagem_historico; ?></p>
    <?php elseif ($historico_recente): ?>
        <h4>Último Histórico (Upload: <?php echo date('d/m/Y H:i', strtotime($historico_recente['data_upload'])); ?>)</h4>
        
        <p><strong>Situação Geral:</strong> <?php echo htmlspecialchars($historico_recente['situacao'] ?? 'N/A'); ?></p>
        <p><strong>Semestres Concluídos:</strong> <?php echo htmlspecialchars($historico_recente['semestre_concluido'] ?? 'Nenhum processado.'); ?></p>
        
        <div class="filtro-container">
            <form method="POST" action="principal.php">
                <label for="filtro_semestre">Filtrar por Semestre:</label>
                <select id="filtro_semestre" name="filtro_semestre" onchange="this.form.submit()">
                    <option value="todos" <?php echo ($filtro_semestre === 'todos' ? 'selected' : ''); ?>>Todos</option>
                    <?php 
                    // Popula o dropdown com os semestres encontrados no banco
                    foreach ($semestres_disponiveis as $semestre): 
                        if ($semestre != '-'): // Ignora o semestre '-' para filtro
                    ?>
                        <option value="<?php echo htmlspecialchars($semestre); ?>" <?php echo ($filtro_semestre === $semestre ? 'selected' : ''); ?>>
                            <?php echo htmlspecialchars($semestre); ?>
                        </option>
                    <?php 
                        endif;
                    endforeach; 
                    // Adiciona a opção para as disciplinas futuras/não definidas
                    ?>
                    <option value="-" <?php echo ($filtro_semestre === '-' ? 'selected' : ''); ?>>Semestre Futuro (-)</option>
                </select>
            </form>
        </div>
        
        <h4>Detalhes das Disciplinas:</h4>
        <?php if (!empty($disciplinas_recentes)): ?>
            <table>
                <thead>
                    <tr>
                        <th>Semestre/Ano</th>
                        <th>Cód. Completo</th>
                        <th>Disciplina</th>
                        <th>CH</th>
                        <th>Nota</th>      
                        <th>Frequência</th>
                        <th>Situação</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($disciplinas_recentes as $disciplina): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($disciplina['semestre'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($disciplina['codigo_disciplina'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($disciplina['nome_disciplina'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($disciplina['carga_horaria'] ?? '-'); ?></td>
                            
                            <td><?php echo htmlspecialchars($disciplina['nota_disciplina'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($disciplina['frequencia_disciplina'] ?? '-'); ?></td>

                            <?php
                                $situacao = $disciplina['situacao_disciplina'] ?? 'Indefinida';
                                $situacao_class = strtolower(str_replace([' ', 'á', 'é', 'ã', 'ç'], ['', 'a', 'e', 'a', 'c'], $situacao));
                                if (!in_array($situacao_class, ['aprovado', 'reprovado', 'cancelado', 'cursando', 'prevista'])) {
                                    $situacao_class = 'indefinido';
                                }
                            ?>
                            <td class="<?php echo $situacao_class; ?>">
                                <?php echo htmlspecialchars($situacao); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p>Nenhuma disciplina encontrada para o filtro **<?php echo htmlspecialchars($filtro_semestre); ?>**.</p>
        <?php endif; ?>

    <?php else: ?>
        <p>Nenhum histórico encontrado. Cole seu histórico na seção acima para ver seu progresso.</p>
    <?php endif; ?>

</body>
</html>