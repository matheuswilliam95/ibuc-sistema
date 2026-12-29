<?php

namespace App\Organization;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Access\RoleCatalog;
use App\Models\AccessAssignment;
use App\Models\LocalUnit;
use App\Models\User;
use App\Waitlist\WaitlistAccess;

final class SecretaryDashboard
{
    public function __construct(private readonly AccessControl $access, private readonly WaitlistAccess $waitlist) {}

    public function sections(User $actor, AccessContext $context, AccessAssignment $binding, LocalUnit $unit): array
    {
        $permissions = array_fill_keys(RoleCatalog::permissions($binding->role), true);
        $region = ['region' => $unit->region_id];
        $scope = $region + ['unit' => $unit->id];
        $accountTools = config('accounts.demo_enabled') && $actor->demo_code === null && $actor->hasAccessEmail();
        $enrollments = $accountTools && isset($permissions['enrollments.manage']);
        $representation = $accountTools && $this->access->permits($actor, $context, 'representation.verify');
        $structure = isset($permissions['structure.view']);

        $sections = [
            'Atendimento às famílias' => [
                $enrollments ? $this->card(
                    'Nova matrícula', 'Cadastre o aluno, escolha a turma e imprima a ficha para assinatura.',
                    'cadastros/edition.webp', route('enrollment.staff.direct.create', $region),
                ) : null,
                $this->waitlist->permissions($actor, $context, $unit)['read'] ? $this->card(
                    'Fila de espera', 'Acompanhe inscrições, registre contatos e prepare matrículas.',
                    'lista-de-espera/responsaveis.webp', route('waitlist.queue', $scope),
                ) : null,
                $enrollments ? $this->card(
                    'Solicitações de matrícula', 'Analise os pedidos enviados pelas famílias.',
                    'cadastros/rule.webp', route('enrollment.staff.index', $region),
                ) : null,
                $enrollments ? $this->card(
                    'Matrículas e histórico', 'Consulte matrículas, documentos assinados e transferências.',
                    'cadastros/edition.webp', route('enrollment.staff.memberships', $region),
                ) : null,
                isset($permissions['students.view']) ? $this->card(
                    'Alunos', 'Consulte as fichas dos alunos e atualize os dados cadastrais.',
                    'lista-de-espera/criancas.webp', route('profiles.students.index', $region),
                ) : null,
                $accountTools && isset($permissions['invitations.manage']) ? $this->card(
                    'Convites às famílias', 'Emita e acompanhe convites de acesso ao IBUC.',
                    'secretaria/convites.webp', route('accounts.invitations', $region),
                ) : null,
                $representation ? $this->card(
                    'Representação familiar', 'Confira solicitações de vínculo entre responsáveis e alunos.',
                    'lista-de-espera/uso-dos-dados.webp', route('representation.review.index', $region),
                ) : null,
            ],
            'Rotina do núcleo' => [
                isset($permissions['calendar.view']) ? $this->card(
                    'Agenda', 'Consulte a programação e crie eventos para o núcleo ou para turmas.',
                    'cadastros/offering.webp', route('calendar.index'),
                ) : null,
                isset($permissions['orders.fulfill']) ? $this->card(
                    'Atender pedidos', 'Confirme pedidos, separe materiais e registre entregas.',
                    'secretaria/entregas.webp', route('orders.fulfillment.index', $region),
                ) : null,
                isset($permissions['orders.request']) ? $this->card(
                    'Pedidos de materiais', 'Consulte o catálogo, faça pedidos e acompanhe o andamento.',
                    'cadastros/module.webp', route('orders.index', $region),
                ) : null,
                isset($permissions['announcements.view']) ? $this->card(
                    'Mural de avisos', 'Leia os comunicados disponíveis neste contexto.',
                    'cadastros/rule.webp', route('announcements.index', $region),
                ) : null,
                isset($permissions['library.view']) ? $this->card(
                    'Acervo privado', 'Encontre orientações e materiais liberados para consulta.',
                    'cadastros/edition.webp', route('library.index', $region),
                ) : null,
            ],
            'Consultas do núcleo' => [
                $structure ? $this->card(
                    'Turmas', 'Consulte as turmas e as listas de alunos do núcleo.',
                    'cadastros/classroom.webp', route('structure.classrooms', $scope),
                ) : null,
                $structure ? $this->card(
                    'Ofertas de módulos', 'Veja os módulos ofertados, os períodos e as vagas previstas.',
                    'cadastros/offering.webp', route('structure.offerings', $scope),
                ) : null,
                $structure ? $this->card(
                    'Currículo', 'Consulte os níveis, as faixas etárias e os módulos da regional.',
                    'cadastros/level.webp', route('structure.curriculum', $scope),
                ) : null,
                $structure ? $this->card(
                    'Equipe e acessos', 'Consulte os colaboradores vinculados ao núcleo e suas funções.',
                    'lista-de-espera/responsaveis.webp', route('team.index', $scope),
                ) : null,
                $structure ? $this->card(
                    'Informações do núcleo', 'Abra os dados do núcleo e os atalhos para seus serviços.',
                    'cadastros/unit.webp', route('structure.units.show', $scope),
                ) : null,
            ],
        ];

        return array_filter(array_map(fn (array $cards) => array_filter($cards), $sections));
    }

    private function card(string $title, string $description, string $image, string $url): array
    {
        return compact('title', 'description', 'image', 'url');
    }
}
