<?php

declare(strict_types=1);

namespace Forwext\App\Web\Support;

use Forwext\App\Web\Auth\StaffAccessDeniedResponse;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Access\Permission\PermissionGate;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Support\Reporting\SupportReportingRepository;
use Forwext\Core\Support\Reporting\SupportReportingService;
use Forwext\Core\Support\Ticket\SupportTicketRepository;

final readonly class SupportStaffDashboardHandler implements RequestHandlerInterface
{
    public function __construct(
        private SupportTicketRepository $tickets,
        private SupportReportingRepository $reporting,
        private ProfileViewerResolver $viewers,
        private PermissionAuthorizer $authorizer,
        private BasePath $basePath,
        private bool $adminSurface = false,
    ) {}

    public function handle(Request $request):Response
    {
        $actor=$this->viewers->resolve($request);
        if($actor===null) return SupportFlowStatusHtml::authenticationRequired(
            $this->basePath,
            'Destek talepleri',
            'Yönetim ekibinin destek kuyruğunu görüntülemek için giriş yapmalısın.',
        );
        try{
            if ($this->adminSurface && !$this->authorizer->allows($actor, PermissionKey::fromString('acp.access'))) {
                throw new PermissionDeniedException($this->authorizer->resolve($actor, PermissionKey::fromString('acp.access')));
            }
            if (!$this->authorizer->allows($actor, PermissionKey::fromString('support.ticket.management_team'))) {
                throw new PermissionDeniedException($this->authorizer->resolve(
                    $actor,
                    PermissionKey::fromString('support.ticket.management_team'),
                ));
            }
            $service=new SupportReportingService(
                $this->tickets,
                $this->reporting,
                new PermissionGate($this->authorizer,$actor),
            );
            return Response::html(SupportStaffDashboardHtml::page($service->staffDashboard(),$this->basePath,$actor->value(),$this->authorizer,$this->adminSurface))
                ->withHeader('Cache-Control','private, no-store')
                ->withHeader('X-Robots-Tag','noindex, nofollow');
        }catch(PermissionDeniedException){
            return StaffAccessDeniedResponse::create(
                $this->basePath,
                $this->adminSurface,
                $this->adminSurface ? '/admin' : '/',
            );
        }
    }
}
