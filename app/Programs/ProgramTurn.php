<?php

namespace App\Programs;

use App\Ai\ChatAgent;
use App\Chat\PendingTurn;
use Laravel\Ai\Approvals\PendingApproval;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Responses\Data\ToolResult;

/**
 * Satu giliran obrolan yang dijawab program resmi, termasuk melanjutkan jawaban yang dijeda.
 */
class ProgramTurn
{
    /**
     * @param  list<array<string, mixed>>  $earlierSteps  langkah sebelum jawabannya dijeda, sudah berisi laporan usulannya
     */
    private function __construct(public readonly ProgramAnswer $answer, private readonly array $earlierSteps) {}

    public static function start(AccountProgram $program, PendingTurn $turn, ChatAgent $agent): self
    {
        $tools = new ProgramTools($agent->tools(), $agent->newPicture(...));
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

        return new self($program->answer(
            $agent->instructions(),
            $turn->model->model,
            ProgramPrompt::content([...$messages, ...$reports === [] ? [] : [new ToolResultMessage(collect($reports))]], $turn->resumes !== null, $tools->picture()),
            $tools,
            $agent->maxSteps(),
            effort: $turn->effort,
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
