<?php

namespace Peppermint\Inbox\Feed;

use Peppermint\AiBrainBridge\Facades\AiBrain;
use Peppermint\AiBrainBridge\Verbund\Bruecke;
use RuntimeException;

/**
 * Die Produkt-Seite: ueber die Bruecke beim AI Brain fragen — und nur dort.
 *
 * Das Brain ist die Nabe und hat selbst eine Inbox; deren Eintraege gehoeren
 * hierher. Andere PRODUKTE werden seit dem 11.12.2026 nicht mehr ueber das
 * Brain abgefragt (pm #11321): Produkte reden direkt miteinander.
 */
class BridgeRemoteSource implements SchreibendeRemoteSource
{
    private const HUB_SLUG = 'ai-brain';

    public function anbieter(): array
    {
        if (! Bruecke::eingerichtet()) {
            // Die Bruecke ist Pflicht, ihre EINRICHTUNG nicht garantiert:
            // AI Brain hat das Paket, ohne es einzurichten — es ist der
            // Hub. Dann bleibt die eigene Inbox, und zwar vollstaendig.
            return [];
        }

        return [$this->hub()];
    }

    /**
     * Die Nabe als Anbieterzeile — von Hand, weil sie in keinem
     * Verzeichnis steht.
     *
     * ## Warum `url` dazugehoert (#1151)
     *
     * {@see FremdeEintraege} macht damit einen noch relativen Verweis
     * absolut. Die Adresse steht in der eigenen Konfiguration: Es ist die,
     * mit der dieses Produkt AI Brain ohnehin anspricht.
     *
     * Ohne sie lieferte die Nabe weiter relative Verweise, solange AI Brain
     * nicht nachgezogen ist — und ein `/bugs/1122` meint in diesem Produkt
     * nichts.
     *
     * @return array{slug: string, key: string, label: string, url: string|null}
     */
    private function hub(): array
    {
        $adresse = trim((string) config('ai-brain-bridge.base_url'));

        return [
            'slug' => self::HUB_SLUG,
            'key' => self::HUB_SLUG,
            'label' => 'AI Brain',
            'url' => $adresse === '' ? null : $adresse,
        ];
    }

    public function holen(string $slug, string $adresse, int $grenze): array
    {
        $this->nurDieNabe($slug);

        return Auspacken::antwort(
            (array) AiBrain::call('list-inbox-entries-tool', $this->mitTypen($slug, ['limit' => $grenze]))
        );
    }

    public function alsGelesen(string $slug, string $adresse, string $art, array $ids): int
    {
        return Auspacken::abgehakt(
            $this->schreiben($slug, Abhaken::TOOL, ['kind' => $art, 'ids' => $ids])
        );
    }

    /**
     * Alles abhaken — ein Aufruf mit `all`, keine Kennungsliste (pm #10227).
     *
     * Ein System auf aelterem Stand kennt `all` nicht und antwortet mit
     * einem Fehler („Missing kind" / „Missing ids"). Der kommt hier als
     * Ausnahme an und NICHT als Null: Wer „alle" drueckt und drueben bleibt
     * alles stehen, muss das sehen.
     */
    public function alleAlsGelesen(string $slug, string $adresse, ?string $art = null): int
    {
        return Auspacken::abgehakt(
            $this->schreiben($slug, Abhaken::TOOL, $this->mitTypen($slug, array_filter(
                ['all' => true, 'kind' => $art],
                static fn ($wert): bool => $wert !== null,
            )))
        );
    }

    public function loeschen(string $slug, string $adresse, string $art, array $ids): int
    {
        return Auspacken::geloescht(
            $this->schreiben($slug, Loeschen::TOOL, ['kind' => $art, 'ids' => $ids])
        );
    }

    public function allesLoeschen(string $slug, string $adresse, string $art): int
    {
        return Auspacken::geloescht(
            $this->schreiben($slug, Loeschen::TOOL, $this->mitTypen($slug, ['kind' => $art, 'all' => true]))
        );
    }

    /**
     * Die gezeigten Arten dieses Systems mitgeben (`inbox.fremde_typen`, pm #10227).
     *
     * Beim Holen UND bei „alle": Sonst haekte „alle als gelesen" drueben
     * Zeilen ab, die hier gar nicht zu sehen sind. Einzelne Kennungen
     * brauchen es nicht — die stammen aus der gezeigten Liste.
     *
     * @param  array<string, mixed>  $argumente
     * @return array<string, mixed>
     */
    private function mitTypen(string $slug, array $argumente): array
    {
        $typen = ((array) config('inbox.fremde_typen', []))[$slug] ?? null;

        if (is_array($typen)) {
            $argumente['types'] = array_values(array_map('strval', $typen));
        }

        return $argumente;
    }

    /**
     * Ein Schreibaufruf an die Nabe.
     *
     * @param  array<string, mixed>  $argumente
     * @return array<mixed>
     */
    private function schreiben(string $slug, string $werkzeug, array $argumente): array
    {
        if (! Bruecke::eingerichtet()) {
            // Ohne Bruecke gibt es keine fremden Zeilen, also auch keine
            // abzuhaken oder zu loeschen. Kaeme hier trotzdem eine an, waere
            // die Herkunft falsch gesetzt — und das gehoert gesagt, nicht
            // gezaehlt.
            throw new RuntimeException('Keine Bruecke eingerichtet — eine fremde Zeile kann hier nicht bearbeitet werden.');
        }

        $this->nurDieNabe($slug);

        return (array) AiBrain::call($werkzeug, $argumente);
    }

    /**
     * Ein anderes System als die Nabe ist hier nicht erreichbar — laut, denn
     * eine leere Antwort laese sich als „dort ist nichts".
     */
    private function nurDieNabe(string $slug): void
    {
        if ($slug !== self::HUB_SLUG) {
            throw new RuntimeException("„{$slug}\" wird nicht ueber AI Brain abgefragt — hier antwortet nur die Nabe selbst.");
        }
    }
}
