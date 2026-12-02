<?php

namespace Tests\Feature;

use App\Services\ApiService;
use App\Services\SimuladoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Models\Usuario;
use Tests\TestCase;

class SimuladoCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_view_posts_to_the_simulado_store_route_with_required_fields(): void
    {
        $context = $this->createSimuladoContext();
        $this->actingAs($context['usuario']);

        $this->get('/simulados/criar')
            ->assertOk()
            ->assertSee('action="'.route('simulados.store').'"', false)
            ->assertSee('name="nm_simulado"', false)
            ->assertSee('name="id_ambiente"', false)
            ->assertSee('name="id_material"', false)
            ->assertSee('name="ids_topicos[]"', false);
    }

    public function test_web_creation_redirects_to_the_created_simulado(): void
    {
        $context = $this->createSimuladoContext();
        $this->actingAs($context['usuario']);

        $this->mock(SimuladoService::class)
            ->shouldReceive('criarSimuladoComIA')
            ->once()
            ->andReturn($context['simulado']);

        $this->post(route('simulados.store'), [
            'id_ambiente' => $context['ambiente'],
            'id_material' => $context['material'],
            'nm_simulado' => 'Novo exame',
            'ids_topicos' => [$context['topico']],
            'qtd_questoes' => 1,
        ])->assertRedirect(route('simulados.resolver', ['id' => $context['simulado']]));
    }

    public function test_api_can_read_update_and_delete_a_simulado(): void
    {
        $context = $this->createSimuladoContext();

        $this->getJson('/api/simulados')
            ->assertOk()
            ->assertJsonPath('data.0.nm_simulado', 'Revisão de teste');

        $this->getJson('/api/simulados/'.$context['simulado'])
            ->assertOk()
            ->assertJsonPath('data.id_simulado', $context['simulado']);

        $this->patchJson('/api/simulados/'.$context['simulado'], [
            'nm_simulado' => 'Revisão atualizada',
            'ids_topicos' => [$context['topico']],
        ])
            ->assertOk()
            ->assertJsonPath('data.nm_simulado', 'Revisão atualizada');

        $this->deleteJson('/api/simulados/'.$context['simulado'])
            ->assertNoContent();

        $this->assertDatabaseMissing('tb_simulado', ['id_simulado' => $context['simulado']]);
        $this->assertDatabaseMissing('tb_simulado_topico', ['id_simulado' => $context['simulado']]);
    }

    public function test_api_creates_a_simulado_through_the_generation_service(): void
    {
        $context = $this->createSimuladoContext();
        Storage::disk('public')->put('materiais/teste.pdf', 'test file');

        $this->mock(SimuladoService::class)
            ->shouldReceive('criarSimuladoComIA')
            ->once()
            ->andReturnUsing(function ($idAmbiente, $nmSimulado, $idsTopicos) {
                $idSimulado = DB::table('tb_simulado')->insertGetId([
                    'id_ambiente' => $idAmbiente,
                    'nm_simulado' => $nmSimulado,
                    'qtd_questoes' => 1,
                ]);
                DB::table('tb_simulado_topico')->insert([
                    'id_simulado' => $idSimulado,
                    'id_topico' => $idsTopicos[0],
                ]);

                return $idSimulado;
            });

        $this->postJson('/api/simulados', [
            'id_ambiente' => $context['ambiente'],
            'id_material' => $context['material'],
            'nm_simulado' => 'Novo simulado',
            'ids_topicos' => [$context['topico']],
            'qtd_questoes' => 1,
        ])
            ->assertCreated()
            ->assertJsonPath('data.nm_simulado', 'Novo simulado');

        $this->assertDatabaseHas('tb_simulado', ['nm_simulado' => 'Novo simulado']);
    }

    public function test_generation_reuses_matching_questions_from_the_database_without_calling_the_api(): void
    {
        $context = $this->createSimuladoContext();

        $this->mock(ApiService::class)
            ->shouldNotReceive('gerarQuestoes');

        $idSimulado = app(SimuladoService::class)->criarSimuladoComIA(
            idAmbiente: $context['ambiente'],
            nmSimulado: 'Simulado reutilizado',
            idsTopicos: [$context['topico']],
            caminhoArquivo: 'unused.pdf',
            qtdQuestoes: 1
        );

        $this->assertDatabaseHas('tb_simulado', [
            'id_simulado' => $idSimulado,
            'qtd_questoes' => 1,
        ]);
        $this->assertDatabaseHas('tb_questoes', [
            'id_simulado' => $idSimulado,
            'ds_enunciado' => 'Enunciado armazenado no banco',
        ]);
        $this->assertDatabaseHas('tb_alternativas', [
            'id_questao' => DB::table('tb_questoes')->where('id_simulado', $idSimulado)->value('id_questao'),
            'ds_alternativa' => 'Alternativa cadastrada',
            'fl_correta' => true,
        ]);
    }

    public function test_generation_calls_the_api_only_for_the_remaining_question_count(): void
    {
        $context = $this->createSimuladoContext();

        $this->mock(ApiService::class)
            ->shouldReceive('gerarQuestoes')
            ->once()
            ->with('material.pdf', ['Tópico de teste'], 1)
            ->andReturn([[
                'nm_topico' => 'Tópico de teste',
                'ds_enunciado' => 'Questão gerada pela API',
                'nu_peso' => 2,
                'alternativas' => [
                    ['ds_alternativa' => 'Resposta correta', 'fl_correta' => true],
                    ['ds_alternativa' => 'Resposta incorreta 1', 'fl_correta' => false],
                    ['ds_alternativa' => 'Resposta incorreta 2', 'fl_correta' => false],
                    ['ds_alternativa' => 'Resposta incorreta 3', 'fl_correta' => false],
                ],
            ]]);

        $idSimulado = app(SimuladoService::class)->criarSimuladoComIA(
            idAmbiente: $context['ambiente'],
            nmSimulado: 'Simulado híbrido',
            idsTopicos: [$context['topico']],
            caminhoArquivo: 'material.pdf',
            qtdQuestoes: 2
        );

        $this->assertDatabaseHas('tb_simulado', [
            'id_simulado' => $idSimulado,
            'qtd_questoes' => 2,
        ]);
        $this->assertDatabaseHas('tb_questoes', [
            'id_simulado' => $idSimulado,
            'ds_enunciado' => 'Questão gerada pela API',
        ]);
        $this->assertSame(
            2,
            DB::table('tb_questoes')->where('id_simulado', $idSimulado)->count()
        );
    }

    public function test_web_can_list_and_update_a_simulado(): void
    {
        $context = $this->createSimuladoContext();
        $this->actingAs($context['usuario']);

        $this->get('/simulados')
            ->assertOk()
            ->assertSee('Revisão de teste');

        $this->put('/simulados/'.$context['simulado'], [
            'id_ambiente' => $context['ambiente'],
            'nm_simulado' => 'Revisão pelo formulário',
            'ids_topicos' => [$context['topico']],
        ])
            ->assertRedirect(route('simulados.index'));

        $this->assertDatabaseHas('tb_simulado', [
            'id_simulado' => $context['simulado'],
            'nm_simulado' => 'Revisão pelo formulário',
        ]);
    }

    public function test_resolver_displays_questions_and_alternatives_from_the_database(): void
    {
        $context = $this->createSimuladoContext();
        $this->actingAs($context['usuario']);

        $response = $this->get('/simulados/'.$context['simulado'].'/resolver')
            ->assertOk()
            ->assertSee('Enunciado armazenado no banco')
            ->assertSee('Alternativa cadastrada')
            ->assertDontSee('Qual comando é utilizado para criar uma trigger');

        $html = $response->getContent();
        $questionDataPosition = strpos($html, 'window.GERASIM_QUESTOES');
        $appScriptPosition = strpos($html, 'js/gerasim.js');
        $this->assertNotFalse($questionDataPosition);
        $this->assertNotFalse($appScriptPosition);
        $this->assertLessThan($appScriptPosition, $questionDataPosition);
    }

    public function test_finishing_a_simulado_saves_answers_and_displays_its_real_result(): void
    {
        $context = $this->createSimuladoContext();
        $this->actingAs($context['usuario']);

        $this->get('/simulados/'.$context['simulado'].'/resolver')
            ->assertOk()
            ->assertSee('action="'.route('simulados.finalizar', ['id' => $context['simulado']]).'"', false)
            ->assertSee('window.GERASIM_QUESTOES', false)
            ->assertSee('Revisão de teste');

        $response = $this->post(route('simulados.finalizar', ['id' => $context['simulado']]), [
            'answers' => [$context['questao'] => $context['alternativa_correta']],
        ]);
        $response->assertRedirect();

        $idTentativa = DB::table('tb_tentativa')->value('id_tentativa');
        $this->assertDatabaseHas('tb_tentativa', [
            'id_tentativa' => $idTentativa,
            'id_simulado' => $context['simulado'],
            'qt_acertos' => 1,
            'qt_erros' => 0,
        ]);
        $this->assertDatabaseHas('tb_tentativa_questao', [
            'id_tentativa' => $idTentativa,
            'id_questao' => $context['questao'],
            'id_alternativa' => $context['alternativa_correta'],
            'bl_resposta' => true,
        ]);

        $this->get(route('tentativas.resultado', ['id' => $idTentativa]))
            ->assertOk()
            ->assertSee('1/1')
            ->assertSee('Alternativa cadastrada')
            ->assertSee('Acertou');

        $this->get(route('tentativas.index'))
            ->assertOk()
            ->assertSee('Revisão de teste')
            ->assertSee('1/1');
    }

    private function createSimuladoContext(): array
    {
        $idUsuario = DB::table('tb_usuario')->insertGetId([
            'nm_usuario' => 'teste',
            'nm_email' => 'teste@example.test',
            'pwd_senha' => 'hash',
        ]);
        $idAmbiente = DB::table('tb_ambiente_estudo')->insertGetId([
            'id_usuario' => $idUsuario,
            'nm_ambiente' => 'Ambiente de teste',
        ]);
        $idMaterial = DB::table('tb_material')->insertGetId([
            'id_ambiente' => $idAmbiente,
            'nm_material' => 'Material de teste',
            'ds_caminho_arquivo' => 'materiais/teste.pdf',
        ]);
        $idTopico = DB::table('tb_topico')->insertGetId([
            'nm_topico' => 'Tópico de teste',
        ]);
        $idSimulado = DB::table('tb_simulado')->insertGetId([
            'id_ambiente' => $idAmbiente,
            'nm_simulado' => 'Revisão de teste',
            'qtd_questoes' => 1,
        ]);
        DB::table('tb_simulado_topico')->insert([
            'id_simulado' => $idSimulado,
            'id_topico' => $idTopico,
        ]);
        $idQuestao = DB::table('tb_questoes')->insertGetId([
            'id_simulado' => $idSimulado,
            'ds_enunciado' => 'Enunciado armazenado no banco',
            'id_topico' => $idTopico,
            'nu_peso' => 1,
        ]);
        $idAlternativaCorreta = DB::table('tb_alternativas')->insertGetId([
            'id_questao' => $idQuestao,
            'ds_alternativa' => 'Alternativa cadastrada',
            'fl_correta' => true,
        ]);
        DB::table('tb_alternativas')->insert([
            'id_questao' => $idQuestao,
            'ds_alternativa' => 'Alternativa incorreta',
            'fl_correta' => false,
        ]);

        return [
            'usuario' => Usuario::findOrFail($idUsuario),
            'ambiente' => $idAmbiente,
            'material' => $idMaterial,
            'topico' => $idTopico,
            'simulado' => $idSimulado,
            'questao' => $idQuestao,
            'alternativa_correta' => $idAlternativaCorreta,
        ];
    }
}
