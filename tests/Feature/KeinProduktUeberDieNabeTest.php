<?php

/*
 * Andere PRODUKTE werden nicht mehr ueber AI Brain abgefragt (pm #11321).
 *
 * Bastian, 10.12.2026: „die tools sollen doch aber untereinander jetzt wieder
 * direkt kommunizieren". Was mit der Nabe selbst spricht (`AiBrain::call()`),
 * bleibt — gesperrt sind nur die drei Gateway-Aufrufe der Bruecke. Gelesen wird
 * der ganze Quelltext, auch Kommentare: Ein Verweis auf einen Weg, den es nicht
 * mehr gibt, schickt den naechsten Leser genau dorthin.
 */
it('ruft die Gateway-API der Bruecke nirgends auf', function (): void {
    $gelesen = 0;
    $treffer = [];

    foreach (['src', 'config', 'resources'] as $ordner) {
        $wurzel = dirname(__DIR__, 2).'/'.$ordner;

        if (! is_dir($wurzel)) {
            continue;
        }

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($wurzel, FilesystemIterator::SKIP_DOTS)) as $datei) {
            $gelesen++;

            if (preg_match('/\b(gateway|providers|anbieterMitGrund)\(/', (string) file_get_contents($datei->getPathname()))) {
                $treffer[] = substr($datei->getPathname(), strlen(dirname(__DIR__, 2)) + 1);
            }
        }
    }

    // Die Untergrenze: Ein Waechter, der nichts liest, ist immer gruen.
    expect($gelesen)->toBeGreaterThan(10)
        ->and($treffer)->toBe([]);
});

// --- Und dasselbe am Verhalten -------------------------------------------

use Peppermint\AiBrainBridge\AiBrainManager;
use Peppermint\AiBrainBridge\Facades\AiBrain;
use Peppermint\AiBrainBridge\Verbund\Bruecke;
use Peppermint\Inbox\Feed\Abhaken;
use Peppermint\Inbox\Feed\BridgeRemoteSource;
use Peppermint\Inbox\Feed\Loeschen;

/** Eine eingerichtete Bruecke, die jeden Gateway-Aufruf laut abweist. */
function nurNabe(): object
{
    $nabe = new class
    {
        public array $aufrufe = [];

        public function call(string $werkzeug, array $argumente = []): array
        {
            $this->aufrufe[] = $werkzeug;

            return ['items' => [['id' => '7', 'kind' => 'notification', 'title' => 'Aus der Nabe']], 'marked' => 1, 'deleted' => 1];
        }

        public function __call(string $name, array $argumente): never
        {
            throw new LogicException("Produkt-Abfrage ueber die Nabe: {$name}()");
        }
    };

    app()->instance(AiBrainManager::class, $nabe);
    Bruecke::vergessen();
    AiBrain::swap($nabe);

    return $nabe;
}

afterEach(fn () => Bruecke::vergessen());

it('nennt die Nabe als einzigen Anbieter', function (): void {
    nurNabe();

    expect(array_column(app(BridgeRemoteSource::class)->anbieter(), 'slug'))->toBe(['ai-brain']);
});

it('holt und schreibt bei der Nabe wie bisher', function (): void {
    $nabe = nurNabe();
    $quelle = app(BridgeRemoteSource::class);

    expect($quelle->holen('ai-brain', 'ich@beispiel.test', 5)['items'])->toHaveCount(1);
    $quelle->alsGelesen('ai-brain', 'ich@beispiel.test', 'notification', ['7']);
    $quelle->loeschen('ai-brain', 'ich@beispiel.test', 'notification', ['7']);

    expect($nabe->aufrufe)->toBe(['list-inbox-entries-tool', Abhaken::TOOL, Loeschen::TOOL]);
});

it('weist ein anderes System laut ab, statt leer zu antworten', function (): void {
    $nabe = nurNabe();
    $quelle = app(BridgeRemoteSource::class);

    expect(fn () => $quelle->holen('peppermint-crm', 'ich@beispiel.test', 5))->toThrow(RuntimeException::class, 'peppermint-crm')
        ->and(fn () => $quelle->alsGelesen('peppermint-crm', 'ich@beispiel.test', 'notification', ['7']))->toThrow(RuntimeException::class, 'peppermint-crm')
        ->and($nabe->aufrufe)->toBe([]);
});
