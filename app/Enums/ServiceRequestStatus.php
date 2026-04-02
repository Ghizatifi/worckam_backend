<?php

namespace App\Enums;

enum ServiceRequestStatus: string
{
    case SENT = 'sent';
    case ACCEPTED = 'accepted';
    case EN_ROUTE = 'en_route';
    case ARRIVED = 'arrived';
    case IN_PROGRESS = 'in_progress';
    case COMPLETED = 'completed';
    case REJECTED = 'rejected';
    case CANCELED = 'canceled';

    /**
     * Transitions valides pour le worker
     */
    public static function validWorkerTransitions(): array
    {
        return [
            self::SENT->value => [self::ACCEPTED->value, self::REJECTED->value],
            self::ACCEPTED->value => [self::EN_ROUTE->value, self::REJECTED->value],
            self::EN_ROUTE->value => [self::ARRIVED->value],
            self::ARRIVED->value => [self::IN_PROGRESS->value],
            self::IN_PROGRESS->value => [self::COMPLETED->value],
        ];
    }

    /**
     * Transitions valides pour le client
     */
    public static function validClientTransitions(): array
    {
        return [
            self::SENT->value => [self::CANCELED->value],
            self::ACCEPTED->value => [self::CANCELED->value], // Optionnel
        ];
    }

    /**
     * Vérifie si une transition est valide
     */
    public static function canTransition(string $from, string $to, bool $isWorker): bool
    {
        $transitions = $isWorker 
            ? self::validWorkerTransitions() 
            : self::validClientTransitions();

        return isset($transitions[$from]) && in_array($to, $transitions[$from]);
    }

    /**
     * Actions suivantes possibles pour le worker
     */
    public static function nextWorkerAction(string $status): ?array
    {
        return match ($status) {
            self::SENT->value => ['label' => 'Accepter', 'next_status' => self::ACCEPTED->value],
            self::ACCEPTED->value => ['label' => 'En route', 'next_status' => self::EN_ROUTE->value],
            self::EN_ROUTE->value => ['label' => 'Arrivé', 'next_status' => self::ARRIVED->value],
            self::ARRIVED->value => ['label' => 'Commencer', 'next_status' => self::IN_PROGRESS->value],
            self::IN_PROGRESS->value => ['label' => 'Terminer', 'next_status' => self::COMPLETED->value],
            default => null,
        };
    }

    /**
     * Vérifier si le statut est terminal
     */
    public static function isTerminal(string $status): bool
    {
        return in_array($status, [
            self::COMPLETED->value,
            self::REJECTED->value,
            self::CANCELED->value,
        ]);
    }

    /**
     * Ordre de progression (pour timeline)
     */
    public static function progressionOrder(): array
    {
        return [
            self::SENT->value,
            self::ACCEPTED->value,
            self::EN_ROUTE->value,
            self::ARRIVED->value,
            self::IN_PROGRESS->value,
            self::COMPLETED->value,
        ];
    }

    /**
     * Index de progression (pour UI)
     */
    public static function progressionIndex(string $status): int
    {
        $order = self::progressionOrder();
        $index = array_search($status, $order);
        return $index !== false ? $index : -1;
    }
}
