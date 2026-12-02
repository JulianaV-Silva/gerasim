<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ApiService
{
    private function enviarRequisicao(string|array $caminhosArquivos, string $prompt, array $responseSchema): array
    {
        set_time_limit(0);

        $apiKey = trim((string) config('services.gemini_key'));
        if ($apiKey === '') {
            throw new RuntimeException('Chave GEMINI_API_KEY não configurada no arquivo .env.');
        }

        $modelo = trim((string) config('services.gemini_model'));
        $modelo = str_starts_with($modelo, 'models/') ? substr($modelo, strlen('models/')) : $modelo;
        if (!preg_match('/^gemini-[a-z0-9.-]+$/', $modelo)) {
            throw new RuntimeException('O valor de GEMINI_MODEL deve ser um nome de modelo Gemini.');
        }

        $parts = [];
        foreach ((array) $caminhosArquivos as $caminhoArquivo) {
            if (!is_file($caminhoArquivo) || !is_readable($caminhoArquivo)) {
                throw new RuntimeException('Não foi possível ler um dos materiais selecionados.');
            }

            $conteudo = file_get_contents($caminhoArquivo);
            $tipo = mime_content_type($caminhoArquivo);
            if ($conteudo === false || $tipo === false) {
                throw new RuntimeException('Não foi possível ler um dos materiais selecionados.');
            }

            $parts[] = ['inline_data' => ['mime_type' => $tipo, 'data' => base64_encode($conteudo)]];
        }

        if ($parts === []) {
            throw new RuntimeException('Nenhum arquivo válido encontrado para envio à IA.');
        }

        $parts[] = ['text' => $prompt];
        $payload = [
            'contents' => [['parts' => $parts]],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'responseSchema' => $responseSchema,
            ],
        ];

        $cliente = Http::baseUrl('https://generativelanguage.googleapis.com/v1beta')
            ->acceptJson()
            ->withHeaders(['x-goog-api-key' => $apiKey])
            ->withOptions(['curl' => [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4]])
            ->withoutRedirecting()
            ->connectTimeout(10);

        try {
            $resposta = $cliente->timeout(120)->post("/models/{$modelo}:generateContent", $payload);
        } catch (ConnectionException $e) {
            if (preg_match('/timed out|timeout|curl error 28/i', $e->getMessage())) {
                throw new RuntimeException('Tempo limite excedido ao aguardar o Gemini, possivelmente pelo tamanho dos arquivos enviados. Tente arquivos menores ou divididos.');
            }

            throw new RuntimeException('Não foi possível conectar ao Gemini. Verifique a conexão e tente novamente.');
        }

        if ($resposta->successful()) {
            return $this->lerResposta($resposta);
        }

        $erro = $this->mensagemDeErro($resposta, $modelo);
        if (in_array($resposta->status(), [404, 429, 500, 502, 503, 504], true)) {
            try {
                $catalogo = $cliente->timeout(10)->get('/models', ['pageSize' => 1000]);
                $alternativo = $this->selecionarModeloAlternativo($catalogo, $modelo);

                if ($alternativo !== null) {
                    $respostaAlternativa = $cliente->timeout(120)->post("/models/{$alternativo}:generateContent", $payload);
                    if ($respostaAlternativa->successful()) {
                        return $this->lerResposta($respostaAlternativa);
                    }

                    $erro .= ' Modelo alternativo: '.$this->mensagemDeErro($respostaAlternativa, $alternativo);
                }
            } catch (ConnectionException) {
                $erro .= ' Não foi possível conectar ao Gemini para tentar outro modelo.';
            }
        }

        throw new RuntimeException($erro);
    }

    private function selecionarModeloAlternativo(Response $catalogo, string $modeloAtual): ?string
    {
        if (!$catalogo->successful()) {
            return null;
        }

        $modelosLite = [];
        $modelosFlash = [];

        foreach ((array) $catalogo->json('models', []) as $modelo) {
            $nome = $modelo['name'] ?? '';
            $metodos = $modelo['supportedGenerationMethods'] ?? [];

            if (!is_string($nome)
                || !is_array($metodos)
                || !preg_match('/^models\/(gemini-(\d+)(?:\.\d+)?-flash(?:-lite)?)$/', $nome, $partes)
                || (int) $partes[2] < 3
                || $partes[1] === $modeloAtual
                || !in_array('generateContent', $metodos, true)) {
                continue;
            }

            if (str_ends_with($nome, '-lite')) {
                $modelosLite[] = $partes[1];
            } else {
                $modelosFlash[] = $partes[1];
            }
        }

        rsort($modelosLite, SORT_NATURAL);
        rsort($modelosFlash, SORT_NATURAL);

        return $modelosLite[0] ?? $modelosFlash[0] ?? null;
    }

    private function mensagemDeErro(Response $resposta, string $modelo): string
    {
        $status = $resposta->status();
        $motivo = match ($status) {
            400 => $resposta->json('error.details.0.reason') === 'API_KEY_INVALID'
                ? 'A chave do Gemini é inválida. Confira GEMINI_API_KEY no .env.'
                : 'O Gemini recusou a solicitação. Confira a chave e o formato do material.',
            401, 403 => 'Verifique se a chave tem acesso à API do Gemini.',
            404 => 'O modelo não está disponível para esta chave ou não aceita generateContent.',
            429 => 'O limite de uso ou a cota do Gemini foi atingido. Confira a cota no Google AI Studio e tente novamente mais tarde.',
            500, 502, 503, 504 => 'O Gemini está temporariamente indisponível. Tente novamente mais tarde.',
            default => 'O Gemini não concluiu a solicitação.',
        };

        return "Gemini (HTTP {$status}, {$modelo}). {$motivo}";
    }

    private function lerResposta(Response $resposta): array
    {
        $candidato = $resposta->json('candidates.0', []);
        $texto = '';

        foreach ((array) ($candidato['content']['parts'] ?? []) as $part) {
            if (empty($part['thought']) && is_string($part['text'] ?? null)) {
                $texto .= $part['text'];
            }
        }

        $texto = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($texto));
        $resultado = json_decode($texto, true);
        if (!is_array($resultado) || !array_is_list($resultado)) {
            if (($candidato['finishReason'] ?? null) === 'MAX_TOKENS') {
                throw new RuntimeException('A resposta do Gemini chegou ao limite de tamanho. Tente revisar menos tópicos por vez.');
            }
            throw new RuntimeException('O Gemini não retornou uma lista válida. Tente novamente.');
        }

        return $resultado;
    }

    /**
     * RF004: Extrai tópicos alinhados à tabela tb_topico (nm_topico, ds_descricao)
     */
    public function extrairTopicos(string $caminhoArquivo): array
    {
        $prompt = "Analise o material de estudo anexo e extraia os principais tópicos teóricos abordados. Seja objetivo nos nomes dos tópicos.";

        $schema = [
            "type" => "ARRAY",
            "items" => [
                "type" => "OBJECT",
                "properties" => [
                    "nm_topico" => ["type" => "STRING"],
                    "ds_descricao" => ["type" => "STRING"]
                ],
                "required" => ["nm_topico", "ds_descricao"]
            ]
        ];

        return $this->enviarRequisicao($caminhoArquivo, $prompt, $schema);
    }

    /**
     * RF006: Gera questões alinhadas às tabelas tb_questoes e tb_alternativas
     */
    public function gerarQuestoes(
        string|array $caminhosArquivos,
        array $topicosEscolhidos,
        int $qtdQuestoes,
        array $quantidadesPorTopico = []
    ): array {
        $listaTopicos = implode(", ", $topicosEscolhidos);

        $prompt = "Com base exclusivamente no material anexo, gere {$qtdQuestoes} questões de múltipla escolha cobrindo os seguintes tópicos: [{$listaTopicos}]. " .
                  "Use os nomes dos tópicos exatamente como fornecidos. Se a quantidade permitir, inclua ao menos uma questão de cada tópico. " .
                  "Cada questão deve ter exatamente 4 alternativas, sendo apenas 1 verdadeira (fl_correta = true). " .
                  "O campo 'nu_peso' deve ser um inteiro de 1 a 3 conforme a dificuldade da questão.".
                  "IMPORTANTE SOBRE AS ALTERNATIVAS:
                    - Varie aleatoriamente a posição da alternativa correta entre os índices 0, 1, 2 e 3 (letras A, B, C e D) ao longo das questões.
                    - Nunca coloque todas as respostas corretas na mesma posição (como sempre na primeira alternativa). Distribua de forma equilibrada entre A, B, C e D.
                    - Todas as alternativas devem ter tamanho e nível de detalhamento semelhantes para não entregar a resposta.";

        if ($quantidadesPorTopico !== []) {
            $prompt .= "\nRespeite exatamente esta quantidade de questões por tópico: "
                .json_encode($quantidadesPorTopico, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).'.';
        }

        $schema = [
            "type" => "ARRAY",
            "items" => [
                "type" => "OBJECT",
                "properties" => [
                    "nm_topico" => ["type" => "STRING"],
                    "ds_enunciado" => ["type" => "STRING"],
                    "nu_peso" => ["type" => "INTEGER"],
                    "alternativas" => [
                        "type" => "ARRAY",
                        "items" => [
                            "type" => "OBJECT",
                            "properties" => [
                                "ds_alternativa" => ["type" => "STRING"],
                                "fl_correta" => ["type" => "BOOLEAN"]
                            ],
                            "required" => ["ds_alternativa", "fl_correta"]
                        ]
                    ]
                ],
                "required" => ["nm_topico", "ds_enunciado", "nu_peso", "alternativas"]
            ]
        ];

        return $this->enviarRequisicao($caminhosArquivos, $prompt, $schema);
    }
}
