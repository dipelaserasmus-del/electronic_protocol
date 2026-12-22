<?php

namespace App\Livewire;

use App\Models\KnownSender;
use App\Models\User;
use App\Policies\ProtocolPolicy;
use App\Services\Senders\SenderList;
use App\Services\Senders\SenderNames;
use App\Support\TagList;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * FR03: Ρυθμίσεις → «Ονομασίες αποστολέων» (administrators): the listed senders, one by one or many at once
 * (cells copied from Excel, a CSV), and the list back as a CSV. What the list is for: App\Services\Senders\SenderNames.
 */
class SendersPage extends Component
{
    /** The sender being added (id null) or changed; null: no form open */
    public ?array $sender = null;

    /** Only the senders with this text in a name or an address */
    public string $search = '';

    /** «Πολλοί μαζί»: open, and what is pasted */
    public bool $manyOpen = false;

    public string $many = '';

    /** @var list<string> what is wrong with the pasted lines */
    public array $manyErrors = [];

    public static function allowed(?User $user): bool
    {
        return $user !== null && ProtocolPolicy::role($user) === ProtocolPolicy::ADMIN;
    }

    public function boot(): void
    {
        abort_unless(self::allowed(Auth::user()), 403);
    }

    public function add(): void
    {
        $this->resetErrorBag();
        $this->manyOpen = false;
        $this->sender = ['id' => null, 'name' => '', 'addresses' => '', 'aliases' => ''];
    }

    public function edit(int $id): void
    {
        $s = KnownSender::findOrFail($id);
        $this->resetErrorBag();
        $this->manyOpen = false;
        $this->sender = ['id' => $s->id, 'name' => $s->name, 'addresses' => implode("\n", $s->addresses), 'aliases' => implode("\n", $s->aliases)];
    }

    public function cancel(): void
    {
        $this->reset('sender', 'manyOpen', 'many', 'manyErrors');
        $this->resetErrorBag();
    }

    public function save(): void
    {
        if ($this->sender === null) {
            return;
        }
        $this->resetErrorBag();
        $text = fn (string $field) => is_scalar($this->sender[$field] ?? null) ? (string) $this->sender[$field] : '';
        $values = SenderList::tidy($text('name'), preg_split('/[\s,;|]+/u', $text('addresses')) ?: [], preg_split('/[\r\n|]+/u', $text('aliases')) ?: []);
        $id = $this->sender['id'] ?? null;
        $stored = $id === null ? null : KnownSender::findOrFail($id);
        $errors = SenderList::errors($values, KnownSender::when($stored, fn ($q) => $q->whereKeyNot($stored->id))->get());
        foreach ($errors as $field => $message) {
            $this->addError("sender.$field", $message);
        }
        if ($errors !== []) {
            return;
        }
        $saved = SenderList::save($stored, $values);
        $this->sender = null;
        $this->dispatch('toast', message: "Αποθηκεύτηκε: {$saved->name}.", type: 'success');
    }

    public function delete(int $id): void
    {
        $s = KnownSender::findOrFail($id);
        SenderList::delete($s);
        if (($this->sender['id'] ?? null) === $id) {
            $this->sender = null;
        }
        $this->dispatch('toast', message: "Αφαιρέθηκε από τη λίστα: {$s->name}.", type: 'success');
    }

    public function openMany(): void
    {
        $this->cancel();
        $this->manyOpen = true;
    }

    public function addMany(): void
    {
        $done = SenderList::import($this->many);
        $this->manyErrors = $done['errors'];
        if ($done['errors'] !== []) {
            return;
        }
        $this->cancel();
        $this->dispatch('toast', message: "Νέοι: {$done['added']} · συμπληρώθηκαν: {$done['changed']} · χωρίς αλλαγή: {$done['same']}.", type: 'success');
    }

    public function download(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        return response()->streamDownload(fn () => print (SenderList::csv()), 'onomasies-apostoleon-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render()
    {
        $names = app(SenderNames::class);
        $find = TagList::fold(trim($this->search));
        $rows = $names->all()
            ->filter(fn (KnownSender $s) => $find === '' || str_contains(TagList::fold(implode("\n", [$s->name, ...$s->addresses, ...$s->aliases])), $find))
            ->sortBy('name', SORT_NATURAL)
            // a name that may be another sender's too is not used to recognise an e-mail: the list says so
            ->map(fn (KnownSender $s) => ['known_sender' => $s, 'unsure' => array_filter(array_combine($s->aliases, array_map(fn ($a) => $names->alsoFits($a, $s->id), $s->aliases)))]);

        return view('livewire.senders-page', ['rows' => $rows, 'total' => $names->all()->count()]);
    }
}
