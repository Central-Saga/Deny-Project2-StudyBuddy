<?php

namespace App\Http\Controllers;

use App\DTOs\CreateQuizDTO;
use App\DTOs\SubmitQuizAttemptDTO;
use App\DTOs\UpdateQuizDTO;
use App\Http\Requests\ListQuizzesRequest;
use App\Http\Requests\StoreQuizRequest;
use App\Http\Requests\SubmitQuizAttemptRequest;
use App\Http\Requests\UpdateQuizRequest;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Services\Quiz\ServiceResult;
use App\Services\QuizService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QuizController extends Controller
{
    public function __construct(private QuizService $quizService) {}

    public function index(ListQuizzesRequest $request)
    {
        $validated = $request->validated();

        return response()->json(
            $this->quizService->list(
                $validated['status'] ?? 'active',
                (int) $request->user()->id
            )
        );
    }

    public function show(int $quiz, Request $request)
    {
        return $this->respond(
            $this->quizService->show($quiz, $request->user()->id)
        );
    }

    public function store(StoreQuizRequest $request)
    {
        $validated = $request->validated();

        return $this->respond(
            $this->quizService->create(CreateQuizDTO::fromArray($validated), $request->user()->id)
        );
    }

    public function update(int $quiz, UpdateQuizRequest $request)
    {
        $quizRow = $this->quizService->findOwnedForUpdate(
            $quiz,
            (int) $request->user()->id,
            'Kamu hanya dapat mengedit kuis milikmu sendiri.'
        );

        if ($quizRow instanceof ServiceResult) {
            return $this->respond($quizRow);
        }

        $validated = $request->validated();

        return $this->respond(
            $this->quizService->update($quiz, $request->user()->id, UpdateQuizDTO::fromArray($validated), $quizRow)
        );
    }

    /**
     * Logical delete: kuis tidak dihapus permanen agar attempt/jawaban tetap tersimpan.
     */
    public function destroy(int $quiz, Request $request)
    {
        return $this->respond(
            $this->quizService->deactivate($quiz, (int) $request->user()->id)
        );
    }

    public function start(int $quiz, Request $request)
    {
        return $this->respond(
            $this->quizService->start($quiz, $request->user()->id)
        );
    }

    public function submit(Quiz $quiz, QuizAttempt $attempt, SubmitQuizAttemptRequest $request)
    {
        $validated = $request->validated();

        return $this->respond(
            $this->quizService->submit(
                (int) $quiz->id,
                (int) $attempt->id,
                (int) $request->user()->id,
                SubmitQuizAttemptDTO::fromArray($validated)
            )
        );
    }

    private function respond(ServiceResult $result): JsonResponse
    {
        return response()->json($result->body, $result->status);
    }
}
