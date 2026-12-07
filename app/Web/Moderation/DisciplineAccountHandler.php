<?php

declare(strict_types=1);

namespace Forwext\App\Web\Moderation;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Http\Security\Csrf\CsrfMiddleware;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\DatabaseConnection;
use Forwext\Core\Moderation\Discipline\DisciplineRepository;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Routing\Router;

final readonly class DisciplineAccountHandler implements RequestHandlerInterface
{
    public function __construct(
        private DisciplineRepository $discipline,
        private ProfileViewerResolver $viewers,
        private BasePath $basePath,
        private DatabaseConnection $database,
    ) {
    }

    public function handle(Request $request): Response
    {
        $userId = $this->viewers->resolve($request);
        if ($userId === null) {
            return Response::text('Unauthorized', 401)->withHeader('Cache-Control', 'no-store');
        }

        if ($request->method()->value === 'POST') {
            $route = $request->attribute(Router::ATTRIBUTE_ROUTE_PARAMETERS, []);
            $actionId = is_array($route) ? ($route['action_id'] ?? null) : null;
            $message = $request->parsedBody()['message'] ?? null;
            if (!is_string($actionId) || preg_match('/^[a-f0-9]{32}$/D', $actionId) !== 1
                || !is_string($message) || trim($message) === '' || strlen(trim($message)) > 3000
            ) {
                return Response::text('İtiraz bilgileri geçersiz.', 400)->withHeader('Cache-Control', 'no-store');
            }
            $action = $this->database->fetchOne(new CompiledQuery(
                'SELECT action_id FROM forwext_discipline_actions WHERE action_id=:action_id AND user_id=:user_id AND appealable=1',
                ['action_id'=>$actionId,'user_id'=>$userId->value()],
            ));
            if ($action === null) {
                return Response::text('Bu işleme itiraz edilemiyor.', 404)->withHeader('Cache-Control', 'no-store');
            }
            $existing = $this->database->fetchValue(new CompiledQuery(
                'SELECT COUNT(*) FROM forwext_discipline_appeals WHERE action_id=:action_id', ['action_id'=>$actionId],
            ));
            if ((int) $existing > 0) {
                return Response::redirect($this->basePath->prepend('/account/discipline?appeal=exists'), 303);
            }
            $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $this->database->execute(new CompiledQuery(
                'INSERT INTO forwext_discipline_appeals(appeal_id,action_id,user_id,message,status,submitted_at_utc) '
                . 'VALUES(:id,:action,:user,:message,\'pending\',:submitted)',
                ['id'=>bin2hex(random_bytes(16)),'action'=>$actionId,'user'=>$userId->value(),
                    'message'=>trim($message),'submitted'=>$now->format('Y-m-d H:i:s.u')],
            ));
            return Response::redirect($this->basePath->prepend('/account/discipline?appeal=submitted'), 303);
        }

        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $appeals = [];
        foreach ($this->database->fetchAll(new CompiledQuery(
            'SELECT action_id,status,decision_key,decision_note FROM forwext_discipline_appeals WHERE user_id=:user_id',
            ['user_id'=>$userId->value()],
        )) as $appeal) {
            $appeals[(string) $appeal['action_id']] = ['status'=>(string) $appeal['status'],
                'decision'=>(string) ($appeal['decision_key'] ?? ''),'note'=>(string) ($appeal['decision_note'] ?? '')];
        }
        return Response::html(DisciplineAccountHtml::page(
            $this->discipline->forUser($userId, 100),
            $this->discipline->activePoints($userId, $now),
            $now,
            $this->basePath,
            $appeals,
            (string) $request->attribute(CsrfMiddleware::ATTRIBUTE_TOKEN, ''),
        ))->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Robots-Tag', 'noindex, nofollow');
    }
}
