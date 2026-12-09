<?php

namespace App\Services\Pra;

use App\Authorization\RiskPermissionCatalog;
use App\Models\User;
use App\Models\WorkflowDefinition;
use Illuminate\Validation\ValidationException;

/**
 * Refuses, at submission, an approval definition PRA cannot safely run
 * (ADR 0032 D1.5). The designer can publish things PRA must not trust: a level
 * with no reject edge would strand a rejected report, and a level offered to a
 * role without `pra.approval.act` would be a task nobody could decide. The check
 * lives here and not in the shared WorkflowDefinitionValidator, because changing
 * that would change the publishability of every other shipped process.
 */
class PraApprovalDefinitionGuard
{
    public const PERMISSION = 'pra.approval.act';

    /** @return list<string> one message per problem, each naming the node */
    public function errors(WorkflowDefinition $definition): array
    {
        $graph = (array) $definition->definition;
        $nodes = collect((array) ($graph['nodes'] ?? []))->keyBy('code');
        $edges = (array) ($graph['edges'] ?? []);
        $errors = [];

        foreach ($nodes as $code => $node) {
            if (($node['type'] ?? null) !== 'approval') {
                continue;
            }

            $name = (string) ($node['name'] ?? $code);

            if (! $this->hasRejectEdgeToRejectedEnd($code, $edges, $nodes->all())) {
                $errors[] = "Approval step \"{$name}\" ({$code}) has no reject edge to a rejected end.";
            }

            foreach ($this->assigneeProblems($node) as $problem) {
                $errors[] = "Approval step \"{$name}\" ({$code}) {$problem}";
            }
        }

        return $errors;
    }

    public function assertUsable(WorkflowDefinition $definition): void
    {
        $errors = $this->errors($definition);

        if ($errors !== []) {
            throw ValidationException::withMessages(['workflow' => [
                'The published PRA approval workflow cannot be used: '.implode(' ', $errors).' Ask an administrator to correct it in the workflow designer.',
            ]]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $edges
     * @param  array<string, array<string, mixed>>  $nodes
     */
    private function hasRejectEdgeToRejectedEnd(string $code, array $edges, array $nodes): bool
    {
        foreach ($edges as $edge) {
            if (($edge['from'] ?? null) !== $code) {
                continue;
            }
            if (! preg_match('/outcome\s*==\s*[\'"]reject[\'"]/', (string) ($edge['when'] ?? ''))) {
                continue;
            }
            $target = $nodes[$edge['to'] ?? ''] ?? null;
            if (($target['type'] ?? null) === 'end' && ($target['outcome'] ?? null) === 'rejected') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return list<string>
     */
    private function assigneeProblems(array $node): array
    {
        $rule = $node['assignee_rule'] ?? 'role';
        $config = (array) ($node['assignee_config'] ?? []);
        $problems = [];

        if ($rule === 'role' || $rule === 'group') {
            $roles = array_values(array_filter(array_map(
                'strval',
                (array) ($config['roles'] ?? $config['role'] ?? [])
            )));

            if ($roles === []) {
                return ['names no role, so no one could decide it.'];
            }

            $catalog = (new RiskPermissionCatalog)->roles();
            foreach ($roles as $role) {
                $granted = $catalog[$role] ?? null;
                if ($granted === null) {
                    $problems[] = "is offered to the unknown role \"{$role}\".";
                } elseif ($granted !== ['*'] && ! in_array(self::PERMISSION, $granted, true)) {
                    $problems[] = "is offered to the role \"{$role}\", which does not hold ".self::PERMISSION.'.';
                }
            }

            return $problems;
        }

        if ($rule === 'user') {
            $user = User::query()->find($config['user_id'] ?? null);
            if ($user === null || ! $user->can(self::PERMISSION)) {
                $problems[] = 'is assigned to a user who does not hold '.self::PERMISSION.'.';
            }
        }

        return $problems;
    }
}
