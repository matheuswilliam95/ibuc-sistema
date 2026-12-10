<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Materials\OrderStatus;
use App\Models\AccessAssignment;
use App\Models\GuardianLink;
use App\Models\MaterialOrder;
use App\Models\MaterialVariant;
use App\Models\User;
use Database\Seeders\MaterialDemoSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\PostgresTestCase;

class MaterialOrderTest extends PostgresTestCase
{
    private MaterialVariant $book;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10T09:00:00-03:00'));
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true]);
        $this->seed(MaterialDemoSeeder::class);
        $this->book = $this->variant('AP-01');
    }

    public function test_catalog_and_requests_follow_the_dependent_and_repeated_submission_creates_one_order(): void
    {
        $guardian = $this->asFamily('lia');
        $outside = $this->variant('AP-01', 'PONTE');
        $fields = ['request_key' => (string) Str::uuid(), 'quantity' => 2];
        $store = route('orders.store', ['material' => $this->book->id]);
        $this->get(route('orders.catalog.index'))->assertOk()->assertSee('Apostila de demonstração')->assertSee('Tamanho M')
            ->assertSee('Tamanho G')->assertDontSee('Apostila do Núcleo Ponte')->assertDontSee('Apostila do Núcleo Farol');
        $this->get(route('orders.create', ['material' => $this->book->id]))->assertOk()->assertSee('Lia Exemplo');
        $this->post(route('orders.store', ['material' => $outside->id]), $fields)->assertNotFound();
        $this->post($store, array_replace($fields, ['quantity' => 9]))->assertSessionHasErrors('quantity');
        $this->post($store, $fields)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($store, $fields)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($store, array_replace($fields, ['quantity' => 1]))->assertStatus(409);

        $record = MaterialOrder::sole();
        $this->assertSame($guardian->dependent_person_id, $record->beneficiary_person_id);
        $this->assertSame($guardian->id, $record->guardian_link_id);
        $this->assertSame(OrderStatus::Submitted, $record->status);
        $this->assertSame(0, $this->book->fresh()->reserved);
        $this->get($this->orderUrl($record, 'show', staff: false))->assertOk()->assertSee('Solicitado')->assertSee('Lia Exemplo')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->asFamily('lucas');
        $this->get(route('orders.catalog.index'))->assertOk()->assertSee('Apostila do Núcleo Ponte')->assertDontSee('Tamanho M');
        $this->get($this->orderUrl($record, 'show', staff: false))->assertNotFound();
    }

    public function test_confirmation_preparation_and_delivery_keep_an_encrypted_receipt_and_protect_stale_forms(): void
    {
        $record = $this->requestBooks();
        $operator = $this->operator();
        $this->get($this->orderUrl($record, 'show'))->assertOk()->assertSee('Confirmar pedido');
        $this->get($this->orderUrl($record, 'delivery.create'))->assertStatus(409);
        $this->ready($record);
        $this->assertSame(2, $this->book->fresh()->reserved);
        $this->assertSame(8, $this->book->fresh()->on_hand);
        $this->from($this->orderUrl($record, 'delivery.create'))->post($this->orderUrl($record, 'delivery.preview'), [
            'request_key' => (string) Str::uuid(), 'version' => $record->version, 'quantity' => 3, 'receiver' => 'Recebedor fictício',
        ])->assertSessionHasErrors('quantity')->assertSessionMissing('_old_input.receiver');

        $first = $this->preview($record, receiver: 'Recebedor fictício');
        $stale = $this->preview($record);
        $this->post($this->orderUrl($record, 'delivery.store'), ['confirmation' => $first])->assertRedirect();
        $this->post($this->orderUrl($record, 'delivery.store'), ['confirmation' => $first])->assertRedirect();
        $this->post($this->orderUrl($record, 'delivery.store'), ['confirmation' => $stale])->assertStatus(409);
        $this->assertSame(OrderStatus::Partial, $record->refresh()->status);
        $this->assertSame(1, $record->remaining());
        $this->assertSame(1, $this->book->fresh()->reserved);
        $this->assertSame(7, $this->book->fresh()->on_hand);
        $receipt = $record->changes()->where('status', 'partial')->sole();
        $this->assertSame(1, $receipt->quantity);
        $this->assertSame($operator->user_id, $receipt->actor_id);
        $this->assertSame($operator->id, $receipt->assignment_id);
        $this->assertSame('Recebedor fictício', $receipt->receiver);
        $this->assertNotSame($receipt->receiver, $receipt->getRawOriginal('receiver'));
        $this->get($this->orderUrl($record, 'show'))->assertOk()->assertSee('Recebedor fictício')->assertSee('Eva Exemplo')->assertSee('Entrega parcial');
        $this->asFamily('lia');
        $this->get($this->orderUrl($record, 'show', staff: false))->assertOk()->assertSee('Entrega parcial')->assertDontSee('Recebedor fictício');
        $this->operator();
        $this->post($this->orderUrl($record, 'delivery.store'), ['confirmation' => $this->preview($record)])->assertRedirect();
        $this->assertSame(OrderStatus::Delivered, $record->refresh()->status);
        $this->assertSame(0, $record->remaining());
        $this->assertSame(0, $this->book->fresh()->reserved);
        $this->assertSame(6, $this->book->fresh()->on_hand);
        $this->assertSame(2, $record->changes()->whereNotNull('quantity')->count());
        $this->get($this->orderUrl($record, 'delivery.create'))->assertStatus(409);
    }

    public function test_cancellation_after_partial_delivery_releases_only_the_undelivered_units(): void
    {
        $record = $this->requestBooks();
        $this->operator();
        $this->ready($record);
        $this->post($this->orderUrl($record, 'delivery.store'), ['confirmation' => $this->preview($record)])->assertRedirect();
        $record->refresh();
        $fields = ['request_key' => (string) Str::uuid(), 'version' => $record->version, 'reason' => 'Cancelamento fictício do saldo.'];
        $this->asFamily('lia');
        $this->post($this->orderUrl($record, 'transition', staff: false), $fields)->assertStatus(409);
        $this->operator();
        $path = $this->orderUrl($record, 'transition', ['operation' => 'cancelar']);
        $this->post($path, $fields)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($path, $fields)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(OrderStatus::Cancelled, $record->refresh()->status);
        $this->assertSame(1, $record->delivered_quantity);
        $this->assertSame(7, $this->book->fresh()->on_hand);
        $this->assertSame(0, $this->book->fresh()->reserved);
        $this->get($this->orderUrl($record, 'show'))->assertOk()->assertSee('Unidades canceladas')->assertDontSee('Registrar entrega');

        $submitted = $this->requestBooks();
        $this->get($this->orderUrl($submitted, 'action', staff: false))->assertOk()->assertSee('Motivo do cancelamento');
        $this->post($this->orderUrl($submitted, 'transition', staff: false), array_replace($fields, [
            'request_key' => (string) Str::uuid(), 'version' => $submitted->version,
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(OrderStatus::Cancelled, $submitted->fresh()->status);
    }

    public function test_reservations_prevent_overselling_and_outdated_stock_counts(): void
    {
        $single = $this->variant('CA-M');
        $first = $this->requestMaterial($single, 1);
        $next = $this->requestMaterial($single, 1);
        $this->operator();
        $base = $single->version;
        $this->advance($first, 'confirmar');
        $this->post($this->orderUrl($next, 'transition', ['operation' => 'confirmar']), $this->changeFields($next))->assertStatus(409);
        $this->assertSame(OrderStatus::Submitted, $next->fresh()->status);
        $this->assertSame(0, $single->fresh()->available());
        $stock = route('orders.fulfillment.catalog.update', ['material' => $single->id]);
        $this->post($stock, ['version' => $base, 'on_hand' => 5, 'active' => '1'])->assertStatus(409);
        $this->post($stock, ['version' => $single->fresh()->version, 'on_hand' => 0, 'active' => '1'])->assertSessionHasErrors('on_hand');
        $this->post($stock, ['version' => $single->fresh()->version, 'on_hand' => 1, 'active' => '0'])->assertRedirect()->assertSessionHasNoErrors();
        $this->advance($first, 'separar');
        $this->advance($first, 'liberar');
        $this->post($this->orderUrl($first, 'delivery.store'), ['confirmation' => $this->preview($first)])->assertRedirect();
        $this->assertSame(0, $single->fresh()->on_hand);
        $this->assertSame(0, $single->fresh()->reserved);
        $this->asFamily('lia');
        $this->get(route('orders.catalog.index'))->assertOk()->assertDontSee('Tamanho M')->assertSee('Tamanho G');
        $this->assertSame(4, $this->variant('CA-G')->on_hand);
    }

    public function test_fulfillment_and_catalog_management_are_confined_to_the_unit(): void
    {
        $record = $this->requestBooks();
        $eva = $this->operator();
        $outside = $this->variant('AP-01', 'PONTE');
        $form = ['code' => 'OUTRO-01', 'product' => 'Apostila adicional fictícia', 'variant' => 'Nível 1',
            'pickup_location' => 'Balcão da secretaria', 'on_hand' => 3, 'local_unit_id' => $outside->local_unit_id];
        $this->post(route('orders.fulfillment.catalog.store'), $form)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('material_variants', ['code' => $form['code'], 'local_unit_id' => $eva->local_unit_id]);
        $this->post(route('orders.fulfillment.catalog.store'), $form)->assertSessionHasErrors('code');
        $this->get(route('orders.fulfillment.catalog.edit', ['material' => $outside->id]))->assertNotFound();
        $other = $eva->replicate()->fill(['local_unit_id' => $outside->local_unit_id]);
        $other->save();
        $this->activate($eva->user, 'assignment', $other->id);
        $this->get(route('orders.fulfillment.catalog.index'))->assertOk()->assertSee('Apostila do Núcleo Ponte')->assertDontSee('Apostila de demonstração');
        $this->get($this->orderUrl($record, 'show'))->assertNotFound();
        $this->post($this->orderUrl($record, 'transition', ['operation' => 'confirmar']), $this->changeFields($record))->assertNotFound();

        $director = AccessAssignment::whereRelation('user', 'demo_code', 'renata')->sole();
        $this->activate($director->user, 'assignment', $director->id);
        $this->get(route('orders.fulfillment.index'))->assertForbidden();
        $this->asFamily('lia');
        $this->get($this->orderUrl($record, 'show'))->assertForbidden();
        config(['structure.demo_enabled' => false]);
        $this->get(route('orders.index'))->assertNotFound();
    }

    public function test_an_inactive_request_power_blocks_delivery_and_the_operator_can_release_the_reserved_stock(): void
    {
        $record = $this->requestBooks();
        $this->operator();
        $this->ready($record);
        $ticket = $this->preview($record);
        GuardianLink::whereKey($record->guardian_link_id)->update(['can_enroll' => false]);
        $this->post($this->orderUrl($record, 'delivery.store'), ['confirmation' => $ticket])->assertStatus(409);
        $this->asFamily('lia');
        $this->get($this->orderUrl($record, 'show', staff: false))->assertOk()->assertSee('Disponível para retirada');
        $this->get(route('orders.create', ['material' => $this->book->id]))->assertForbidden();
        $this->operator();
        $this->post($this->orderUrl($record, 'transition', ['operation' => 'cancelar']),
            $this->changeFields($record) + ['reason' => 'Vínculo fictício alterado.'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(0, $this->book->fresh()->reserved);
        $this->assertSame(8, $this->book->fresh()->on_hand);
    }

    public function test_a_collaborator_requests_for_their_own_account_in_the_professional_context(): void
    {
        $binding = AccessAssignment::whereRelation('user', 'demo_code', 'ana')->whereRelation('classroom.offering', 'code', 'OFERTA-DEMO')->sole();
        $this->activate($binding->user, 'assignment', $binding->id);
        $form = ['request_key' => (string) Str::uuid(), 'quantity' => 1];
        $this->post(route('orders.store', ['material' => $this->variant('AP-01', 'PONTE')->id]), $form)->assertNotFound();
        $this->post(route('orders.store', ['material' => $this->book->id]), $form)->assertRedirect()->assertSessionHasNoErrors();
        $record = MaterialOrder::sole();
        $this->assertSame($binding->id, $record->request_assignment_id);
        $this->assertNull($record->beneficiary_person_id);
        $this->get($this->orderUrl($record, 'show', staff: false))->assertOk()->assertSee('Ana Exemplo');
        $link = GuardianLink::where('guardian_person_id', $binding->user->person_id)->sole();
        $this->activate($binding->user, 'family', $link->id);
        $this->get($this->orderUrl($record, 'show', staff: false))->assertNotFound();
    }

    private function variant(string $code, string $unit = 'JARDIM'): MaterialVariant
    {
        return MaterialVariant::whereRelation('localUnit', 'code', $unit)->where('code', $code)->sole();
    }

    private function asFamily(string $child): GuardianLink
    {
        $actor = User::where('demo_code', 'bruno')->sole();
        $link = GuardianLink::where('guardian_person_id', $actor->person_id)->whereRelation('dependent', 'reference', 'DEMO-T07-'.$child)->sole();
        $this->activate($actor, 'family', $link->id);

        return $link;
    }

    private function operator(): AccessAssignment
    {
        $binding = AccessAssignment::whereRelation('user', 'demo_code', 'eva')->whereRelation('localUnit', 'code', 'JARDIM')->sole();
        $this->activate($binding->user, 'assignment', $binding->id);

        return $binding;
    }

    private function activate(User $actor, string $kind, int $id): void
    {
        $this->actingAs($actor)->withSession([AccessControl::SESSION_KEY => (new AccessContext($actor->id, $kind, $id))->toArray()]);
    }

    private function requestBooks(): MaterialOrder
    {
        return $this->requestMaterial($this->book, 2);
    }

    private function requestMaterial(MaterialVariant $variant, int $quantity): MaterialOrder
    {
        $this->asFamily('lia');
        $key = (string) Str::uuid();
        $this->post(route('orders.store', ['material' => $variant->id]), ['request_key' => $key, 'quantity' => $quantity])
            ->assertRedirect()->assertSessionHasNoErrors();

        return MaterialOrder::where('public_id', $key)->sole();
    }

    private function orderUrl(MaterialOrder $order, string $name, array $extra = [], bool $staff = true): string
    {
        return route(($staff ? 'orders.fulfillment.' : 'orders.').$name, ['order' => $order->public_id] + $extra);
    }

    private function changeFields(MaterialOrder $order): array
    {
        return ['request_key' => (string) Str::uuid(), 'version' => $order->version];
    }

    private function advance(MaterialOrder $order, string $operation): void
    {
        $this->post($this->orderUrl($order, 'transition', compact('operation')), $this->changeFields($order))
            ->assertRedirect()->assertSessionHasNoErrors();
        $order->refresh();
    }

    private function ready(MaterialOrder $order): void
    {
        foreach (['confirmar', 'separar', 'liberar'] as $operation) {
            $this->advance($order, $operation);
        }
        $this->assertSame(OrderStatus::Ready, $order->status);
    }

    private function preview(MaterialOrder $order, int $quantity = 1, string $receiver = 'Bruno Exemplo'): string
    {
        return $this->post($this->orderUrl($order, 'delivery.preview'), $this->changeFields($order) + compact('quantity', 'receiver'))
            ->assertOk()->assertSee('Confirmação de entrega')->viewData('ticket');
    }
}
