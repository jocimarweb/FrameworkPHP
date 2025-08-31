<?php

namespace App\DAO;

use FW\DB\Connection;
use App\Session\Login as SessionLogin;

class GenericDAO extends Connection
{


    /**
     * Método genérico para inserir ou atualizar dados em uma tabela.
     *
     * @param string $tableName O nome da tabela.
     * @param array $data Um array associativo com os dados a serem inseridos/atualizados (coluna => valor).
     * @param string $primaryKey O nome da coluna da chave primária (ex: 'id').
     * @return bool True se a operação for bem-sucedida, false caso contrário.
     */
    public function save($tableName, $data, $primaryKey = 'id')
    {
        // Verifica se é uma atualização (se a chave primária está presente nos dados)
        if (isset($data[$primaryKey]) && $data[$primaryKey] !== null && $data[$primaryKey] !== '') {
            return $this->update($tableName, $data, $primaryKey);
        } else {
            return $this->insert($tableName, $data);
        }
    }


    /**
     * Método privado para inserir dados.
     *
     * @param string $tableName O nome da tabela.
     * @param array $data Um array associativo com os dados a serem inseridos.
     * @return bool True se a inserção for bem-sucedida, false caso contrário.
     */
    private function insert($tableName, $data)
    {

        $columns = implode(", ", array_keys($data));
        $placeholders = ":" . implode(", :", array_keys($data));

        $sql = "INSERT INTO {$tableName} ({$columns}) VALUES ({$placeholders})";

        try {
            $stmt = $this->getConn()->prepare($sql);

            // Bind dos parâmetros
            foreach ($data as $key => $value) {
                $stmt->bindValue(":" . $key, $value);
            }
            // Executa a consulta
            // Retorna o id do registro inserido
            if ($stmt->execute()) {
                return $this->getConn()->lastInsertId(); // Retorna o ID do último registro inserido
            } else {
                return false; // Retorna false se a execução falhar
            }
        } catch (\PDOException $e) {
            error_log("Erro ao inserir dados na tabela {$tableName}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Método privado para atualizar dados.
     *
     * @param string $tableName O nome da tabela.
     * @param array $data Um array associativo com os dados a serem atualizados.
     * @param string $primaryKey O nome da coluna da chave primária.
     * @return bool True se a atualização for bem-sucedida, false caso contrário.
     */
    private function update($tableName, $data, $primaryKey)
    {
        $setClauses = [];
        foreach ($data as $key => $value) {
            if ($key !== $primaryKey) { // Não atualiza a chave primária
                $setClauses[] = "{$key} = :{$key}";
            }
        }
        $setClause = implode(", ", $setClauses);

        $sql = "UPDATE {$tableName} SET {$setClause} WHERE {$primaryKey} = :{$primaryKey}";

        try {
            $stmt = $this->getConn()->prepare($sql);

            // Bind dos parâmetros
            foreach ($data as $key => $value) {
                $stmt->bindValue(":" . $key, $value);
            }

            return $stmt->execute();
        } catch (\PDOException $e) {
            error_log("Erro ao atualizar dados na tabela {$tableName}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Método genérico para excluir um registro de uma tabela.
     *
     * @param string $tableName O nome da tabela.
     * @param string $primaryKey O nome da coluna da chave primária (ex: 'id').
     * @param mixed $idValue O valor da chave primária do registro a ser excluído.
     * @return bool True se a exclusão for bem-sucedida, false caso contrário.
     */
    public function delete($tableName, $primaryKey, $idValue)
    {
        $sql = "DELETE FROM {$tableName} WHERE {$primaryKey} = :{$primaryKey}";

        try {
            $stmt = $this->getConn()->prepare($sql);
            $stmt->bindValue(":" . $primaryKey, $idValue);

            return $stmt->execute();
        } catch (\PDOException $e) {
            error_log("Erro ao excluir registro da tabela {$tableName}: " . $e->getMessage());
            return false;
        }
    }


    /**
     * Método genérico para listar registros de uma tabela, com ou sem cláusula WHERE e suporte a JOINS.
     *
     * @param string $tableName O nome da tabela principal.
     * @param array $options Um array de opções para a consulta:
     * - 'columns': (string) Colunas a serem selecionadas (ex: 't1.id, t2.nome' ou '*'), padrão '*'.
     * - 'where': (array) Array associativo para a cláusula WHERE (coluna => valor), opcional.
     * - 'orderBy': (string) String para a cláusula ORDER BY (ex: 'nome ASC, idade DESC'), opcional.
     * - 'limit': (string) String para a cláusula LIMIT (ex: '10', '5,10'), opcional.
     * - 'joins': (array) Array de joins. Cada join é um array:
     * - 'type': (string) Tipo de JOIN ('INNER', 'LEFT', 'RIGHT').
     * - 'table': (string) Nome da tabela a ser juntada.
     * - 'on': (string) Condição ON do JOIN (ex: 't1.id = t2.id_tabela1').
     * @return array Um array de arrays associativos contendo os registros, ou um array vazio em caso de erro/nenhum resultado.
     */
    public function read($tableName, $options = [])
    {
        $columns = $options['columns'] ?? '*';
        $where = $options['where'] ?? [];
        $orderBy = $options['orderBy'] ?? '';
        $limit = $options['limit'] ?? '';
        $joins = $options['joins'] ?? [];

        $sql = "SELECT {$columns} FROM {$tableName}";
        $params = [];

        // Adiciona os JOINS
        foreach ($joins as $join) {
            $type = strtoupper($join['type'] ?? 'INNER'); // Default para INNER JOIN
            $joinTable = $join['table'] ?? '';
            $onCondition = $join['on'] ?? '';

            if (empty($joinTable) || empty($onCondition)) {
                error_log("Erro no JOIN: Tabela ou condição ON ausente.");
                return []; // Retorna vazio se o JOIN for malformado
            }
            $sql .= " {$type} JOIN {$joinTable} ON {$onCondition}";
        }

        // Adiciona a cláusula WHERE
        if (!empty($where)) {
            $whereClauses = [];
            foreach ($where as $column => $value) {
                // Para permitir flexibilidade com operadores, você pode estender isso.
                // Por enquanto, ele assume igualdade.
                // Ex: ['idade' => ['>', 25]] -> "idade > :idade"
                // Implementação básica para igualdade:
                $whereClauses[] = "{$column} = :where_" . str_replace('.', '_', $column); // Evita conflito de placeholder
                $params[":where_" . str_replace('.', '_', $column)] = $value;
            }
            $sql .= " WHERE " . implode(" AND ", $whereClauses);
        }

        // Adiciona ORDER BY
        if (!empty($orderBy)) {
            $sql .= " ORDER BY {$orderBy}";
        }

        // Adiciona LIMIT
        if (!empty($limit)) {
            $sql .= " LIMIT {$limit}";
        }

        try {
            $stmt = $this->getConn()->prepare($sql);

            // Bind dos parâmetros
            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value);
            }

            $stmt->execute();
            return $stmt->fetchAll(\PDO::FETCH_ASSOC); // Retorna um array de arrays associativos
        } catch (\PDOException $e) {
            error_log("Erro ao listar dados da tabela {$tableName}: " . $e->getMessage());
            return []; // Retorna um array vazio em caso de erro
        }
    }

    /**
     * Realiza o login do usuário verificando email e senha.
     * @param string $email O email do usuário.
     * @param string $senha A senha do usuário.
     * @return bool Retorna true se o login for bem-sucedido, false caso contrário.
     */
    public function login($email, $senha)
    {
        $sql = "SELECT * FROM login WHERE email = :email AND status = 'A' LIMIT 1";

        try {
            $stmt = $this->getConn()->prepare($sql);
            $stmt->bindValue(':email', $email);
            $stmt->execute();
            $login = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$login || !password_verify($senha, $login['senha'])) {
                return false;
            }

            // Buscar nome do usuário
            $sqlUsuario = "SELECT id, nome, foto FROM usuarios WHERE fk_login_id = :login_id LIMIT 1";
            $stmtUsuario = $this->getConn()->prepare($sqlUsuario);
            $stmtUsuario->bindValue(':login_id', $login['id']);
            $stmtUsuario->execute();
            $usuario = $stmtUsuario->fetch(\PDO::FETCH_ASSOC);

            $primeiroNome = explode(' ', $usuario['nome'])[0];
            // Salvar sessão
            SessionLogin::salvarUsuario([
                'id' => $usuario['id'],
                'loginId' => $login['id'],
                'email' => $login['email'],
                'nome' => $usuario['nome'] ?? 'Usuário',
                'primeiroNome' => $primeiroNome,
                'foto' => $usuario['foto'] ?? null,
                'status' => $login['status'],
                'verificado' => $login['verificado'],
                'super' => $login['super'],
            ]);

            return true;
        } catch (\PDOException $e) {
            error_log("Erro ao realizar login do email: $email. Erro: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Método para verificar se o usuário existe no banco de dados. Para login com Google.
     * Cadastra o usuário se não existir. E se existir, adicionar a sessão o usuário.
     * @param array $usuario Dados do usuário a serem verificados.
     * @return bool Retorna true se o usuário foi cadastrado ou já existia, false em caso de erro.
     */
    public function loginGoogle($usuarioGoogle) // Renomeado para clareza
    {
        /**
         * Realiza o login com Google.
         * 1. Se o usuário já existe e tem Google vinculado, faz o login.
         * 2. Se o usuário já existe (cadastrado com senha) mas não tem Google vinculado, VINCULA e faz o login.
         * 3. Se o usuário não existe, CRIA a conta e faz o login.
         */
        if (!$usuarioGoogle || empty($usuarioGoogle['email'])) {
            error_log("Dados do usuário ou e-mail não fornecidos para login com Google.");
            return false;
        }

        try {
            // Busca o usuário APENAS pelo e-mail.
            $sql = "SELECT * FROM login WHERE email = :email LIMIT 1";
            $stmt = $this->getConn()->prepare($sql);
            $stmt->bindValue(':email', $usuarioGoogle['email']);
            $stmt->execute();
            $loginExistente = $stmt->fetch(\PDO::FETCH_ASSOC);

            $loginId = null;

            if ($loginExistente) {
                // CASO A: O usuário JÁ EXISTE.
                $loginId = $loginExistente['id'];

                // Verifica se a conta já está vinculada ao Google. Se não, vincula.
                if ($loginExistente['google'] == 0) {
                    $sqlLink = "UPDATE login SET google = 1, verificado = 'S' WHERE id = :id";
                    $stmtLink = $this->getConn()->prepare($sqlLink);
                    $stmtLink->bindValue(':id', $loginId);
                    $stmtLink->execute();
                }
            } else {
                // O usuário NÃO EXISTE. Vamos criá-lo.
                $resultadoCriar = $this->criarUsuarioGoogle($usuarioGoogle);
                if (!$resultadoCriar) {
                    error_log("Erro ao criar novo usuário com Google: " . $usuarioGoogle['email']);
                    return false;
                }
                $loginId = $resultadoCriar['loginId'];
            }

            // Com o loginId garantido (seja de um usuário existente ou novo),
            // buscamos os dados completos para a sessão.
            $sqlUsuario = "SELECT u.id, u.nome, u.foto, l.id AS loginId, l.email, l.status, l.verificado, l.super
                       FROM login AS l
                       JOIN usuarios AS u ON l.id = u.fk_login_id
                       WHERE l.id = :login_id LIMIT 1";

            $stmtUsuario = $this->getConn()->prepare($sqlUsuario);
            $stmtUsuario->bindValue(':login_id', $loginId);
            $stmtUsuario->execute();
            $usuarioParaSessao = $stmtUsuario->fetch(\PDO::FETCH_ASSOC);

            if ($usuarioParaSessao) {
                
                // Salva os dados na sessão e redireciona.
                $primeiroNome = explode(' ', $usuarioParaSessao['nome'])[0];
                SessionLogin::salvarUsuario([
                    'id' => $usuarioParaSessao['id'],
                    'loginId' => $usuarioParaSessao['loginId'],
                    'email' => $usuarioParaSessao['email'],
                    'nome' => $usuarioParaSessao['nome'],
                    'primeiroNome' => $primeiroNome,
                    'foto' => $usuarioParaSessao['foto'] ?? null,
                    'status' => $usuarioParaSessao['status'],
                    'verificado' => $usuarioParaSessao['verificado'],
                    'super' => $usuarioParaSessao['super'],
                ]);

                header('Location: /');
                exit;
            }

            return false; // Falha caso não encontre o usuário após criar/vincular

        } catch (\PDOException $e) {
            error_log("Erro no processo de login com Google: " . $e->getMessage());
            return false;
        }
    }



    private function criarUsuarioGoogle($usuario)
    {
        // Pega o GenericDAO
        $genericDAO = new GenericDAO();

        // Cria o login para o usuário
        $dataLogin = [
            'email' => $usuario['email'],
            'senha' => null, // Senha não é necessária para login com Google
            'status' => 'A', // Ativo
            'verificado' => 'S', // Verificado
            'token' => null,
            'super' => 'N', // Não é super usuário
            'google' => 1, // Indica que é um login via Google
            'fk_categoria_usuario_id' => 1 // Defina a cidade padrão
        ];

        // Salva o login no banco de dados
        $resultadoLogin = $genericDAO->save('login', $dataLogin);
        // Se o login foi criado com sucesso, cria o usuário associado
        if ($resultadoLogin) {
            // Cria o usuário associado ao login
            $dataUsuario = [
                'nome' => $usuario['name'],
                'fk_login_id' => $resultadoLogin,
                'foto' => $usuario['picture'] ?? null, // Foto do usuário, se disponível
                'data_cadastro' => date('Y-m-d'),
                'status' => 'A', // Ativo
                'fk_cidades_id' => 1, // Defina a cidade padrão
            ];
            // Salva o usuário no banco de dados
            $idUsuario = $genericDAO->save('usuarios', $dataUsuario);
            // retorna o ID do usuário recém-criado e o login ID
            return ['usuarioId' => $idUsuario, 'loginId' => $resultadoLogin];
        }
        return false;
    }

    public function gerarTokenUnico()
    {
    $token = bin2hex(random_bytes(4));
    return strtoupper(substr($token, 0, 8));
    }
}
