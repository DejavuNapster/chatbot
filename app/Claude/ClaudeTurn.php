<?php

namespace App\Claude;

use App\Ai\ChatAgent;
use App\Chat\PendingTurn;
use Laravel\Ai\Approvals\PendingApproval;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Responses\Data\ToolResult;

/**
 * Satu giliran obrolan yang dijawab Claude Code, termasuk melanjutkan jawaban yang dijeda.
 */
class ClaudeTurn
{
    /**
     * @param  list<array<string, mixed>>  $earlierSteps  langkah sebelum jawabannya dijeda, sudah berisi laporan usulannya
     */
    private function __construct(public readonly ClaudeAnswer $answer, private readonly array $earlierSteps) {}

    public static function start(ClaudeProgram $program, PendingTurn $turn, ChatAgent $agent): self
    {
        $tools = new ClaudeTools($agent->tools());
        $steps = $turn->resumes->steps ?? [];
        $reports = [];

        foreach ($steps as $number => $step) {
            foreach ($step['tool_calls'] as $index => $call) {
                if (PendingApproval::isPending($call)) {
                    $report = $tools->report($call['name'], $call['arguments'], $call['id']);
                    $steps[$number]['tool_calls'][$index]['result'] = $report;
                    $reports[] = new ToolResult($call['id'], $call['name'], $call['arguments'], $report);
                }
            }
        }

        $messages = $agent->preparedMessages($turn->resumes === null ? new UserMessage($turn->text, $turn->attachments()) : null);

        return new self(new ClaudeAnswer(
            $program,
            $agent->instructions(),
            $turn->model->model,
            ClaudePrompt::content([...$messages, ...$reports === [] ? [] : [new ToolResultMessage(collect($reports))]], $turn->resumes !== null),
            $tools,
            ChatAgent::MAX_STEPS,
        ), $steps);
    }

    /**
     * Semua langkah jawaban ini, dari sebelum dijeda sampai sekarang.
     *
     * @return list<array<string, mixed>>
     */
    public function steps(): array
    {
        return [...$this->earlierSteps, ...$this->answer->steps()];
    }
}
