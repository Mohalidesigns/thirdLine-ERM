<?php

return [
    'object_type_code' => 'pra_request',
    'default_sla_hours' => 120, // 5 days default turnaround
    'withdrawal_window_hours' => 24,
    'request_types' => [
        'new_product' => 'New Product',
        'process_change' => 'Process Change',
        'system_enhancement' => 'System Enhancement',
        'other' => 'Other',
    ],
    'urgencies' => [
        'low' => 'Low',
        'medium' => 'Medium',
        'high' => 'High',
        'critical' => 'Critical',
    ],
    'ai' => [
        'enabled' => env('PRA_AI_ENABLED', true),
        'queue' => env('PRA_AI_QUEUE', 'pra-ai'),
        'job_timeout' => 240,
        'capabilities' => [
            'draft_assessment' => true,
        ],

        // ADR 0032 D4 E5: hosts a PRA draft may be sent to, beyond loopback and
        // the RFC 1918 ranges (which are always allowed). Names only: there is
        // no DNS lookup, because a lookup can be rebound.
        'self_hosted_hosts' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('PRA_AI_SELF_HOSTED_HOSTS', ''))
        ))),

        // ADR 0032 D4 E3: the raw model response is cleared after this many days
        // by `pra:prune-ai-responses`. The parsed ai_draft version is the record.
        'raw_response_retention_days' => 90,

        // ADR 0032 D6.20: graph types traversed one hop from an affected
        // application, and the caps on what is taken.
        'traversal_types' => ['risk', 'control'],
        'traversal_per_application' => 10,
        'traversal_total' => 25,

        // ADR 0032 D4: tenant-scoped learning by retrieval (calibration only, never citable).
        'learning' => [
            'enabled' => env('PRA_AI_LEARNING_ENABLED', true),
            'max_assessments' => 3,
            'max_feedback' => 5,
            'lookback_months' => 18,
            'budget_share' => 0.25,
        ],
    ],

    // ADR 0032 D4 (A3): characters per token used to derive the prompt budget
    // from the gateway's declared `num_ctx`, the TPRM derivation.
    'chars_per_token' => 3.5,

    'graph' => [
        'relationship_code' => 'relates_to',
    ],

    // ADR 0032 D3: the attestation shown beside the checkbox and stored
    // verbatim on the row. Placeholders: {reference} {version} {decision}.
    'signoff' => [
        'statement' => 'I have reviewed risk assessment {reference} (version {version}) and I record my decision: {decision}. '
            .'I confirm this is my own decision, taken in my own name.',
    ],

    // ADR 0032 D5: required on a return, a clarification request and a withdrawal.
    'reason_codes' => [
        'return' => [
            'insufficient_evidence' => 'Insufficient evidence',
            'rating_disagreed' => 'Rating not supported',
            'mitigations_inadequate' => 'Mitigations inadequate',
            'scope_unclear' => 'Scope unclear',
            'other' => 'Other',
        ],
        'clarification' => [
            'missing_information' => 'Missing information',
            'scope_unclear' => 'Scope unclear',
            'technical_detail' => 'Technical detail needed',
            'documents_needed' => 'Supporting documents needed',
            'other' => 'Other',
        ],
        'withdrawal' => [
            'no_longer_needed' => 'No longer needed',
            'duplicate_request' => 'Duplicate request',
            'scope_changed' => 'Scope changed',
            'submitted_in_error' => 'Submitted in error',
            'other' => 'Other',
        ],
    ],

    'analytics' => [
        // Open-request ageing buckets, in days (ADR 0032 D5).
        'ageing_buckets_days' => [2, 5, 10, 20],
    ],
];
