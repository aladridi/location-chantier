<?php

namespace App\Controller;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Repository\HomeSupportRepository;
use InvalidArgumentException;

class HomeSupportController
{
    private const ICONS = ['search', 'geo-alt', 'headset', 'calendar-check', 'envelope', 'shield-check', 'tools'];

    public function __construct(private HomeSupportRepository $support) {}

    public function showPublic(): Response
    {
        $content = $this->support->get();
        return (new Response())->json(['data' => $content['enabled'] ? $content : null]);
    }

    public function show(): Response
    {
        return (new Response())->json(['data' => $this->support->get()]);
    }

    public function update(Request $request): Response
    {
        try {
            $content = $this->validatedContent($request->toArray());
        } catch (InvalidArgumentException $error) {
            return (new Response())->json(['error' => $error->getMessage()], 400);
        }

        $this->support->save($content);
        return (new Response())->json(['data' => $content]);
    }

    private function validatedContent(array $data): array
    {
        $enabled = $data['enabled'] ?? null;
        $cards = $data['cards'] ?? null;
        if (!is_bool($enabled)) {
            throw new InvalidArgumentException('Indiquez si la section doit être affichée sur l’accueil.');
        }
        if (!is_array($cards) || !array_is_list($cards) || count($cards) > 4) {
            throw new InvalidArgumentException('La section peut contenir jusqu’à quatre cartes.');
        }
        if ($enabled && $cards === []) {
            throw new InvalidArgumentException('Ajoutez au moins une carte pour afficher la section.');
        }

        return [
            'enabled' => $enabled,
            'title' => $this->text($data, 'title', 'Titre de la section', 100),
            'description' => $this->text($data, 'description', 'Introduction', 250, required: false),
            'cards' => array_map($this->validatedCard(...), $cards, array_keys($cards)),
        ];
    }

    private function validatedCard(mixed $card, int $index): array
    {
        $prefix = 'Carte ' . ($index + 1);
        if (!is_array($card) || !in_array($card['icon'] ?? null, self::ICONS, true)) {
            throw new InvalidArgumentException("$prefix · Sélectionnez une icône proposée.");
        }

        $label = $this->text($card, 'label', "$prefix · Libellé du bouton", 50, required: false);
        $href = $this->text($card, 'href', "$prefix · Destination", 500, required: false);
        if (($label === '') !== ($href === '')) {
            throw new InvalidArgumentException("$prefix · Renseignez ensemble le libellé et la destination du bouton.");
        }
        if ($href !== '' && !$this->isValidDestination($href)) {
            throw new InvalidArgumentException("$prefix · Saisissez un chemin interne, une adresse HTTPS, mailto: ou tel: valide.");
        }

        return [
            'icon' => $card['icon'],
            'title' => $this->text($card, 'title', "$prefix · Titre", 80),
            'description' => $this->text($card, 'description', "$prefix · Description", 200, required: false),
            'label' => $label,
            'href' => $href,
        ];
    }

    private function text(array $data, string $key, string $label, int $max, bool $required = true): string
    {
        $value = $data[$key] ?? '';
        if (!is_string($value)) {
            throw new InvalidArgumentException("$label · Saisissez du texte.");
        }
        $value = trim($value);
        if ($required && $value === '') {
            throw new InvalidArgumentException("$label · Ce champ est obligatoire.");
        }
        if (mb_strlen($value) > $max) {
            throw new InvalidArgumentException("$label · Saisissez au maximum $max caractères.");
        }
        return $value;
    }

    private function isValidDestination(string $href): bool
    {
        if (preg_match('/[\x00-\x20\x7f]/', $href) || str_contains($href, '\\')) {
            return false;
        }

        return match (true) {
            str_starts_with($href, '/') => !str_starts_with($href, '//'),
            str_starts_with($href, 'https://') => filter_var($href, FILTER_VALIDATE_URL) !== false,
            str_starts_with($href, 'mailto:') => filter_var(substr($href, 7), FILTER_VALIDATE_EMAIL) !== false,
            str_starts_with($href, 'tel:') => preg_match('/^\+?[0-9]{3,20}$/D', substr($href, 4)) === 1,
            default => false,
        };
    }
}
