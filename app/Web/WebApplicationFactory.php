<?php

declare(strict_types=1);

namespace Forwext\App\Web;

use DateTimeZone;
use Forwext\App\Web\Advertising\AdvertisingClickHandler;
use Forwext\App\Web\Advertising\AdvertisingManageHandler;
use Forwext\App\Web\Advertising\AdvertisingMiddleware;
use Forwext\App\Web\Advertising\AdvertisingRenderer;
use Forwext\App\Web\Account\AccountDashboardHandler;
use Forwext\App\Web\Account\AccountDataExportHandler;
use Forwext\App\Web\Account\AccountPreferencesHandler;
use Forwext\App\Web\Account\AccountSessionsHandler;
use Forwext\App\Web\Admin\AdminCommunityHandler;
use Forwext\App\Web\Admin\AdminTagSeoHandler;
use Forwext\App\Web\Admin\AdminDashboardHandler;
use Forwext\App\Web\Admin\AdminAccessMiddleware;
use Forwext\App\Web\Admin\AdminSidebarNavigationHandler;
use Forwext\App\Web\Admin\AdminModuleManagerHandler;
use Forwext\App\Web\Admin\PublicNavigationHandler;
use Forwext\App\Web\Admin\SystemIntegrationHandler;
use Forwext\App\Web\Admin\SystemOperationsHandler;
use Forwext\App\Web\Appearance\AppearanceGuideHandler;
use Forwext\App\Web\Appearance\SiteBackgroundManageHandler;
use Forwext\App\Web\Appearance\SiteBackgroundCssHandler;
use Forwext\App\Web\Appearance\SiteBackgroundImageHandler;
use Forwext\App\Web\Appearance\SiteBrandLogoHandler;
use Forwext\App\Web\Appearance\LayoutBuilderExportHandler;
use Forwext\App\Web\Appearance\LayoutBuilderHandler;
use Forwext\App\Web\Api\V1\ApiV1RouteRegistrar;
use Forwext\App\Web\Api\V1\ApiV1RoutingErrorResponder;
use Forwext\App\Web\PublicReference\PublicRoutingErrorResponder;
use Forwext\App\Web\PublicReference\PublicErrorResponseMiddleware;
use Forwext\App\Web\Navigation\StaffShortcutsMiddleware;
use Forwext\App\Web\Auth\AuthenticationRequiredResponseDecorator;
use Forwext\App\Web\Appearance\ThemeAssetHandler;
use Forwext\App\Web\Appearance\ThemeManageHandler;
use Forwext\App\Web\Analytics\AnalyticsRequestMiddleware;
use Forwext\App\Web\Analytics\ForumAnalyticsHandler;
use Forwext\App\Web\Analytics\ContentEngagementHandler;
use Forwext\App\Web\Analytics\OperationsAnalyticsHandler;
use Forwext\App\Web\Analytics\CommerceAnalyticsHandler;
use Forwext\App\Web\Analytics\AnalyticsReportBuilderHandler;
use Forwext\App\Web\Analytics\AnalyticsReportExportHandler;
use Forwext\App\Web\Auth\EmailVerificationHandler;
use Forwext\App\Web\Auth\AccountSecurityHandler;
use Forwext\App\Web\Auth\OAuthCallbackHandler;
use Forwext\App\Web\Auth\OAuthStartHandler;
use Forwext\App\Web\Auth\LoginHandler;
use Forwext\App\Web\Auth\DuoMfaCallbackHandler;
use Forwext\App\Web\Auth\MfaEnrollmentHandler;
use Forwext\App\Web\Auth\LogoutHandler;
use Forwext\App\Web\Auth\PasswordResetHandler;
use Forwext\App\Web\Auth\PasswordResetRequestHandler;
use Forwext\App\Web\Auth\RegisterHandler;
use Forwext\App\Web\Bug\BugAttachmentDownloadHandler;
use Forwext\App\Web\Bug\BugReportDetailHandler;
use Forwext\App\Web\Bug\BugReportFormHandler;
use Forwext\App\Web\Bug\BugStaffDashboardHandler;
use Forwext\App\Web\Bug\BugStaffExportHandler;
use Forwext\App\Web\Bug\MyBugReportsHandler;
use Forwext\App\Web\ContentManager\ContentManagerHandler;
use Forwext\App\Web\ContentManager\ContentManagerOperationHandler;
use Forwext\App\Web\Community\ForumStatsHandler;
use Forwext\App\Web\Community\OnlineUsersHandler;
use Forwext\App\Web\Community\PresenceHeartbeatHandler;
use Forwext\App\Web\Community\PresencePreferenceHandler;
use Forwext\App\Web\Community\PresenceRequestGuard;
use Forwext\App\Web\Conversation\DirectConversationHandler;
use Forwext\App\Web\Editor\EditorLinkPreviewHandler;
use Forwext\App\Web\Editor\EditorMentionLookupHandler;
use Forwext\App\Web\Editor\EditorPreviewHandler;
use Forwext\App\Web\Editor\EditorQuoteHandler;
use Forwext\App\Web\Editor\EditorSpellcheckHandler;
use Forwext\App\Web\Editor\SpellcheckDictionaryHandler;
use Forwext\App\Web\EasterEgg\EasterEggManageHandler;
use Forwext\App\Web\EasterEgg\EasterEggMiddleware;
use Forwext\App\Web\EasterEgg\EasterEggRenderer;
use Forwext\App\Web\Forum\AttachmentCsrfTokenHandler;
use Forwext\App\Web\Forum\AttachmentDownloadHandler;
use Forwext\App\Web\Forum\AttachmentDownloadResponseFactory;
use Forwext\App\Web\Forum\AttachmentFinalizeHandler;
use Forwext\App\Web\Forum\AttachmentServiceResolver;
use Forwext\App\Web\Forum\AttachmentStageHandler;
use Forwext\App\Web\Forum\ForumIndexHandler;
use Forwext\App\Web\Forum\ForumViewHandler;
use Forwext\App\Web\Forum\TagDiscoveryHandler;
use Forwext\App\Web\Forum\DiscussionWatchHandler;
use Forwext\App\Web\Forum\ForumMarkReadHandler;
use Forwext\App\Web\Forum\ThreadViewHandler;
use Forwext\App\Web\Forum\ThreadSolutionHandler;
use Forwext\App\Web\Forum\WatchedContentHandler;
use Forwext\App\Web\Forum\ThreadCreateHandler;
use Forwext\App\Web\Forum\ThreadReplyHandler;
use Forwext\App\Web\Forum\PostEditHandler;
use Forwext\App\Web\Forum\ThreadFreshnessHandler;
use Forwext\App\Web\Forum\VerifiedUploadedAttachmentReader;
use Forwext\App\Web\Notification\NotificationInboxHandler;
use Forwext\App\Web\Notification\NotificationRealtimeHandler;
use Forwext\App\Web\Notification\NotificationRealtimeSseHandler;
use Forwext\App\Web\Notification\NotificationSoundCategoryHandler;
use Forwext\App\Web\Notification\NotificationSoundCsrfTokenHandler;
use Forwext\App\Web\Notification\NotificationSoundSettingsHandler;
use Forwext\App\Web\Notification\NotificationSettingsHandler;
use Forwext\App\Web\Moderation\DisciplineAccountHandler;
use Forwext\App\Web\Moderation\ThreadFreshnessPolicyHandler;
use Forwext\App\Web\Moderation\ThreadFreshnessReviewHandler;
use Forwext\App\Web\Marketplace\MarketplaceBrowseHandler;
use Forwext\App\Web\Marketplace\MarketplaceCartHandler;
use Forwext\App\Web\Marketplace\MarketplaceCartItemHandler;
use Forwext\App\Web\Marketplace\MarketplaceCheckoutHandler;
use Forwext\App\Web\Marketplace\MarketplaceCategoryManageHandler;
use Forwext\App\Web\Marketplace\MarketplaceDetailHandler;
use Forwext\App\Web\Marketplace\MarketplaceDeliveryManageHandler;
use Forwext\App\Web\Marketplace\MarketplaceOrderDeliveryHandler;
use Forwext\App\Web\Marketplace\MarketplaceExternalSaleManageHandler;
use Forwext\App\Web\Marketplace\MarketplaceExternalSaleRedirectHandler;
use Forwext\App\Web\Marketplace\MarketplaceExternalSaleWarningHandler;
use Forwext\App\Web\Marketplace\MarketplaceInternalSaleManageHandler;
use Forwext\App\Web\Marketplace\MarketplaceManageHandler;
use Forwext\App\Web\Marketplace\MarketplaceMediaDownloadHandler;
use Forwext\App\Web\Marketplace\MarketplaceMediaUploadHandler;
use Forwext\App\Web\Marketplace\MarketplaceReviewHandler;
use Forwext\App\Web\Marketplace\MarketplaceOrderDetailHandler;
use Forwext\App\Web\Marketplace\MarketplaceOrdersHandler;
use Forwext\App\Web\Marketplace\MarketplaceWalletHandler;
use Forwext\App\Web\Marketplace\MarketplaceWalletSummaryHandler;
use Forwext\App\Web\Marketplace\MarketplaceSellerPayoutHandler;
use Forwext\App\Web\Marketplace\MarketplaceSellerPayoutManageHandler;
use Forwext\App\Web\Marketplace\MarketplaceSellerHandler;
use Forwext\App\Web\MinecraftServer\MinecraftServerDirectoryHandler;
use Forwext\App\Web\MinecraftServer\MinecraftServerDetailHandler;
use Forwext\App\Web\MinecraftServer\MinecraftServerCompareHandler;
use Forwext\App\Web\MinecraftServer\MinecraftServerSeasonsHandler;
use Forwext\App\Web\MinecraftServer\MinecraftServerVoteHandler;
use Forwext\App\Web\MinecraftServer\MinecraftServerUpdatesHandler;
use Forwext\App\Web\MinecraftServer\MinecraftServerStatisticsHandler;
use Forwext\App\Web\MinecraftServer\MinecraftServerManageHandler;
use Forwext\App\Web\MinecraftServer\MinecraftServerClaimHandler;
use Forwext\App\Web\MinecraftServer\MinecraftServerTeamHandler;
use Forwext\App\Web\MinecraftServer\MinecraftServerVoteSettingsHandler;
use Forwext\App\Web\MinecraftServer\MinecraftServerVoteFeedHandler;
use Forwext\App\Web\Payment\MarketplaceOrderPaymentHandler;
use Forwext\App\Web\Payment\PaymentManageHandler;
use Forwext\App\Web\Payment\PaymentWebhookHandler;
use Forwext\App\Web\PublicReference\PublicReferenceHandler;
use Forwext\App\Web\Profile\ActivityFeedHandler;
use Forwext\App\Web\Profile\AuthSessionProfileViewerResolver;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\App\Web\Profile\CustomProfileUrlHandler;
use Forwext\App\Web\Profile\MemberHoverCardHandler;
use Forwext\App\Web\Profile\MemberDirectoryHandler;
use Forwext\App\Web\Profile\MemberLeaderboardHandler;
use Forwext\App\Web\Profile\StaffDirectoryHandler;
use Forwext\App\Web\Profile\ProfileActivityCsrfTokenHandler;
use Forwext\App\Web\Profile\ProfileActivityDeleteHandler;
use Forwext\App\Web\Profile\ProfileActivitySettingsHandler;
use Forwext\App\Web\Profile\ProfileSettingsHandler;
use Forwext\App\Web\Profile\ProfileActivityWallRenderer;
use Forwext\App\Web\Profile\ProfileCommentsHandler;
use Forwext\App\Web\Profile\ProfileContentHandler;
use Forwext\App\Web\Profile\ProfileMediaHandler;
use Forwext\App\Web\Profile\AccountAvatarHandler;
use Forwext\App\Web\Profile\AccountIdentityHandler;
use Forwext\App\Web\Profile\AccountPublicProfileHandler;
use Forwext\App\Web\Profile\ProfileMusicHandler;
use Forwext\App\Web\Profile\ProfilePostReactionHandler;
use Forwext\App\Web\Profile\ProfilePostsHandler;
use Forwext\App\Web\Profile\ProfileRecentActivityRenderer;
use Forwext\App\Web\Profile\ProfileUrlSettingsHandler;
use Forwext\App\Web\Profile\ProfileViewHandler;
use Forwext\App\Web\Promotion\PromotionManageHandler;
use Forwext\App\Web\Reward\RewardManageHandler;
use Forwext\App\Web\Portfolio\PortfolioIndexHandler;
use Forwext\App\Web\Portfolio\PortfolioManageHandler;
use Forwext\App\Web\Portfolio\PortfolioMediaDownloadHandler;
use Forwext\App\Web\Portfolio\PortfolioMediaUploadHandler;
use Forwext\App\Web\Portfolio\PortfolioProjectHandler;
use Forwext\App\Web\Referral\ReferralAccountHandler;
use Forwext\App\Web\Referral\ReferralManageHandler;
use Forwext\App\Web\Referral\ReferralRedirectHandler;
use Forwext\App\Web\Social\BookmarkListHandler;
use Forwext\App\Web\Social\InteractionCsrfTokenHandler;
use Forwext\App\Web\Social\PostBookmarkHandler;
use Forwext\App\Web\Social\ReactionReceivedHandler;
use Forwext\App\Web\Social\RelationshipAccountHandler;
use Forwext\App\Web\Social\PostReactionHandler;
use Forwext\App\Web\Social\UserRelationshipHandler;
use Forwext\App\Web\Search\SearchHandler;
use Forwext\App\Web\Search\ThreadDiscoveryHandler;
use Forwext\App\Web\Faq\FaqArticleHandler;
use Forwext\App\Web\Faq\FaqArticleIdHandler;
use Forwext\App\Web\Faq\FaqIndexHandler;
use Forwext\App\Web\Faq\FaqManageHandler;
use Forwext\App\Web\Faq\FaqSupportDraftHandler;
use Forwext\App\Web\Giveaway\GiveawayDetailHandler;
use Forwext\App\Web\Giveaway\GiveawayEnterHandler;
use Forwext\App\Web\Giveaway\GiveawayIndexHandler;
use Forwext\App\Web\Giveaway\GiveawayManageHandler;
use Forwext\App\Web\Giveaway\GiveawayProofHandler;
use Forwext\App\Web\CommunityGroup\CommunityGroupIndexHandler;
use Forwext\App\Web\CommunityGroup\CommunityGroupMineHandler;
use Forwext\App\Web\CommunityGroup\CommunityGroupDetailHandler;
use Forwext\App\Web\CommunityGroup\CommunityGroupCoverHandler;
use Forwext\App\Web\Support\MyTicketsHandler;
use Forwext\App\Web\Support\SupportAttachmentDownloadHandler;
use Forwext\App\Web\Support\SupportStaffDashboardHandler;
use Forwext\App\Web\Support\SupportTicketDetailHandler;
use Forwext\App\Web\Support\SupportTicketFormHandler;
use Forwext\App\Web\Subscription\SubscriptionAccountHandler;
use Forwext\App\Web\Subscription\SubscriptionManageHandler;
use Forwext\App\Web\Subscription\SubscriptionPurchaseHandler;
use Forwext\App\Web\Subscription\SubscriptionWebhookHandler;
use Forwext\App\Web\Store\ForumStoreHandler;
use Forwext\App\Web\Store\ForumStoreWebhookHandler;
use Forwext\App\Web\Trophy\TrophyManageHandler;
use Forwext\Core\Advertising\AdvertisingService;
use Forwext\Core\Advertising\DatabaseAdvertisingRepository;
use Forwext\Core\Analytics\AnalyticsEventRecorder;
use Forwext\Core\Analytics\AnalyticsEventRegistry;
use Forwext\Core\Analytics\AnalyticsPrivacyHasher;
use Forwext\Core\Analytics\DatabaseAnalyticsRepository;
use Forwext\Core\Analytics\Dashboard\DatabaseForumAnalyticsRepository;
use Forwext\Core\Analytics\Dashboard\ForumAnalyticsService;
use Forwext\Core\Analytics\Engagement\DatabaseSearchTermAnalyticsRepository;
use Forwext\Core\Analytics\Engagement\SearchAnalyticsService;
use Forwext\Core\Analytics\Engagement\SearchTermPolicy;
use Forwext\Core\Analytics\Engagement\ContentEngagementService;
use Forwext\Core\Analytics\Engagement\DatabaseContentEngagementRepository;
use Forwext\Core\Analytics\Operations\DatabaseOperationsAnalyticsRepository;
use Forwext\Core\Analytics\Operations\OperationsAnalyticsService;
use Forwext\Core\Analytics\Commerce\CommerceAnalyticsService;
use Forwext\Core\Analytics\Commerce\DatabaseCommerceAnalyticsRepository;
use Forwext\Core\Admin\AdminInformationArchitectureService;
use Forwext\Core\Admin\Community\AdminCommunitySection;
use Forwext\Core\Admin\Community\AdminCommunityService;
use Forwext\Core\Admin\Dashboard\AdminActionQueueService;
use Forwext\Core\Admin\Integration\GeneratedConfigStore;
use Forwext\Core\Admin\Integration\SystemIntegrationCatalog;
use Forwext\Core\Admin\Integration\SystemIntegrationService;
use Forwext\Core\Discord\DiscordBotApiClient;
use Forwext\Core\Discord\DiscordIntegrationAdminService;
use Forwext\Core\Discord\DiscordRoleSyncService;
use Forwext\Core\Discord\DiscordForumNotifier;
use Forwext\Core\Admin\Operations\SystemBackupService;
use Forwext\Core\Admin\Operations\SystemLogReader;
use Forwext\Core\Admin\Operations\SystemMaintenanceSchedulerCatalog;
use Forwext\Core\Staff\CommunityStaffLifecycleService;
use Forwext\Core\Admin\Operations\SystemOperationsService;
use Forwext\Core\Admin\Navigation\AdminNavigationRegistry;
use Forwext\Core\Admin\Navigation\DatabaseAdminNavigationPreferenceRepository;
use Forwext\Core\Admin\Navigation\PublicNavigationService;
use Forwext\Core\Analytics\Access\AnalyticsAccessService;
use Forwext\Core\Api\V1\DatabasePrivateApiV1ReadRepository;
use Forwext\Core\Api\V1\DatabasePublicApiV1ReadRepository;
use Forwext\Core\Api\V1\Security\ApiV1CredentialResolver;
use Forwext\Core\Api\V1\Security\DatabaseApiV1CredentialRepository;
use Forwext\Core\Api\V1\Security\PermissionEngineApiV1AccountPermissionChecker;
use Forwext\Core\Analytics\Report\AnalyticsReportService;
use Forwext\Core\Analytics\Report\DatabaseAnalyticsReportRepository;
use Forwext\Core\Audit\CoreAuditRecorder;
use Forwext\Core\Audit\DatabaseAuditEventStore;
use Forwext\Core\Capability\CapabilityResolver;
use Forwext\Core\Capability\DatabaseServerCapabilityProbe;
use Forwext\Core\Conversation\DatabaseDirectConversationRepository;
use Forwext\Core\Conversation\DirectConversationRepository;
use Forwext\Core\Auth\AuthenticationFingerprint;
use Forwext\Core\Auth\Challenge\DatabaseAuthChallengeTokenStore;
use Forwext\Core\Auth\Credential\DatabaseCredentialStore;
use Forwext\Core\Auth\Credential\PasswordCredentialProvisioner;
use Forwext\Core\Auth\Delivery\MailAuthLinkDelivery;
use Forwext\Core\Auth\Device\DatabaseDeviceRepository;
use Forwext\Core\Auth\Login\AuthenticationService;
use Forwext\Core\Auth\Login\DatabaseAuthenticationRateLimiter;
use Forwext\Core\Auth\Login\DatabaseLoginHistoryRecorder;
use Forwext\Core\Auth\Mfa\Challenge\MfaChallengeStore;
use Forwext\Core\Auth\Mfa\MfaFactorAvailability;
use Forwext\Core\Auth\Mfa\Email\DatabaseMfaEmailCodeService;
use Forwext\Core\Auth\Mfa\Enrollment\PendingMfaEnrollmentService;
use Forwext\Core\Auth\Mfa\Policy\DatabaseMfaPolicyResolver;
use Forwext\Core\Auth\Mfa\Policy\DatabaseMfaUserGroupProvider;
use Forwext\Core\Auth\Mfa\Login\DatabaseMfaLoginGate;
use Forwext\Core\Auth\Mfa\Login\MfaLoginCompletionService;
use Forwext\Core\Auth\Mfa\Passkey\DatabasePasskeyService;
use Forwext\Core\Auth\Mfa\Passkey\WebAuthnLibEngine;
use Forwext\Core\Auth\Mfa\Recovery\RecoveryCodeService;
use Forwext\Core\Auth\Mfa\Totp\DatabaseTotpService;
use Forwext\Core\Auth\Mfa\TrustedDevice\TrustedDeviceService;
use Forwext\Core\Auth\Mfa\Duo\DuoUniversalPromptClient;
use Forwext\Core\Auth\OAuth\DatabaseConnectedAccountStore;
use Forwext\Core\Auth\OAuth\DatabaseOAuthTransactionStore;
use Forwext\Core\Auth\OAuth\NativeOAuthHttpClient;
use Forwext\Core\Auth\OAuth\OAuthConnectedAccountService;
use Forwext\Core\Auth\OAuth\OAuthProviderRegistryFactory;
use Forwext\Core\Auth\Password\NativePasswordHasher;
use Forwext\Core\Auth\Password\PasswordHashPolicy;
use Forwext\Core\Auth\Password\PasswordResetService;
use Forwext\Core\Auth\Remember\RememberTokenService;
use Forwext\Core\Auth\Session\AuthSessionManager;
use Forwext\Core\Auth\Session\DatabaseAuthSessionIndex;
use Forwext\Core\Bug\Conversation\DatabaseBugReportConversationRepository;
use Forwext\Core\Bug\Conversation\NotificationBugReportNotifier;
use Forwext\Core\Bug\Diagnostic\BugBrowserDeviceClassifier;
use Forwext\Core\Bug\Diagnostic\BugDiagnosticContextCollector;
use Forwext\Core\Bug\Diagnostic\DatabaseBugDiagnosticContextRepository;
use Forwext\Core\Bug\Intake\DatabaseBugReportIntakeRepository;
use Forwext\Core\Bug\Report\DatabaseBugReportRepository;
use Forwext\Core\Bug\Staff\DatabaseBugStaffRepository;
use Forwext\Core\Config\ConfigLoader;
use Forwext\Core\Config\ConfigRepository;
use Forwext\Core\Content\Manager\ContentManagerOperationProcessor;
use Forwext\Core\Content\Manager\ContentManagerService;
use Forwext\Core\Content\Manager\DatabaseContentManagerOperationRepository;
use Forwext\Core\Content\Manager\DatabaseContentManagerRepository;
use Forwext\Core\Content\Pipeline\ForumContentPipelineFactory;
use Forwext\Core\Content\Spellcheck\AuthorizerSpellcheckPermissionResolver;
use Forwext\Core\Content\Spellcheck\DatabaseSpellcheckDictionaryRepository;
use Forwext\Core\Content\Spellcheck\SpellcheckProviderRegistry;
use Forwext\Core\Content\Spellcheck\SpellcheckService;
use Forwext\Core\Content\Spellcheck\TurkishSpellcheckProvider;
use Forwext\Core\Database\DatabaseConfig;
use Forwext\Core\Database\DatabaseConnection;
use Forwext\Core\Database\PdoConnectionFactory;
use Forwext\Core\Deployment\AdvancedRuntimeFactory;
use Forwext\Core\Domain\Access\Appearance\DatabaseRoleAppearanceRepository;
use Forwext\Core\Domain\Access\DatabaseUserAccessAssignmentProvider;
use Forwext\Core\Domain\Access\Permission\Analyzer\PermissionAnalyzer;
use Forwext\Core\Domain\Access\Permission\DatabasePermissionRuleRepository;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionEngine;
use Forwext\Core\Domain\User\DatabaseUserRepository;
use Forwext\Core\Domain\User\EmailAddress;
use Forwext\Core\EasterEgg\DatabaseEasterEggRepository;
use Forwext\Core\EasterEgg\EasterEggService;
use Forwext\Core\Faq\DatabaseFaqRepository;
use Forwext\Core\Faq\FaqService;
use Forwext\Core\Minecraft\Server\DatabaseMinecraftServerRepository;
use Forwext\Core\Minecraft\Server\MinecraftServerService;
use Forwext\Core\Faq\SupportBridge\DatabaseFaqSupportBridgeRepository;
use Forwext\Core\Faq\SupportBridge\FaqSupportBridgeService;
use Forwext\Core\Faq\Search\FaqSearchAccessScopeProvider;
use Forwext\Core\Forum\Attachment\AttachmentInspector;
use Forwext\Core\Forum\Attachment\AttachmentQuotaPolicy;
use Forwext\Core\Forum\Attachment\DatabaseAttachmentRepository;
use Forwext\Core\Forum\Attachment\GdAttachmentThumbnailGenerator;
use Forwext\Core\Forum\Attachment\ImageMetadataSanitizer;
use Forwext\Core\Forum\Editor\BbCodeRenderer;
use Forwext\Core\Forum\Editor\CrossThreadQuoteService;
use Forwext\Core\Forum\Editor\DatabaseMentionSuggestionProvider;
use Forwext\Core\Forum\Editor\EditorLimits;
use Forwext\Core\Forum\Editor\EditorPreviewService;
use Forwext\Core\Forum\Editor\LinkPreviewService;
use Forwext\Core\Forum\Editor\LinkPreviewUrlPolicy;
use Forwext\Core\Forum\Editor\NativeHostAddressResolver;
use Forwext\Core\Forum\Editor\PinnedHttpsLinkPreviewTransport;
use Forwext\Core\Forum\Editor\SafeEditorLinkPolicy;
use Forwext\Core\Forum\Editor\SafeLinkEmbedResolver;
use Forwext\Core\Forum\Editor\UserMentionResolver;
use Forwext\Core\Forum\Discovery\DatabaseForumPublicReader;
use Forwext\Core\Forum\Freshness\DatabaseThreadFreshnessRepository;
use Forwext\Core\Forum\Freshness\ThreadFreshnessNotifier;
use Forwext\Core\Forum\Freshness\ThreadFreshnessService;
use Forwext\Core\Forum\Moderation\DatabaseContentModerationRepository;
use Forwext\Core\Forum\Moderation\DatabaseModerationAuditStore;
use Forwext\Core\Forum\Node\DatabaseForumNodeRepository;
use Forwext\Core\Forum\Post\DatabasePostRepository;
use Forwext\Core\Forum\Metadata\DatabaseForumMetadataRepository;
use Forwext\Core\Forum\Metadata\DatabaseTagSeoContentRepository;
use Forwext\Core\Forum\State\DatabaseDiscussionStateRepository;
use Forwext\Core\Forum\Stats\ForumStatsService;
use Forwext\Core\Forum\Thread\DatabaseThreadRepository;
use Forwext\Core\Forum\Thread\DatabaseThreadSolutionRepository;
use Forwext\Core\Forum\Thread\ThreadTypeRegistry;
use Forwext\Core\Giveaway\DatabaseGiveawayDrawRepository;
use Forwext\Core\Giveaway\DatabaseGiveawayEligibilityContextProvider;
use Forwext\Core\Giveaway\DatabaseGiveawayParticipationRepository;
use Forwext\Core\Giveaway\DatabaseGiveawayRepository;
use Forwext\Core\Giveaway\GiveawayDrawAlgorithm;
use Forwext\Core\Giveaway\GiveawayDrawService;
use Forwext\Core\Giveaway\GiveawayFingerprint;
use Forwext\Core\Giveaway\GiveawayNotifier;
use Forwext\Core\Giveaway\GiveawayParticipationService;
use Forwext\Core\Giveaway\GiveawayService;
use Forwext\Core\Giveaway\Search\GiveawaySearchAccessScopeProvider;
use Forwext\Core\Health\DatabaseConnectivityHealthCheck;
use Forwext\Core\Health\HealthService;
use Forwext\Core\Health\RuntimeEnvironmentHealthCheck;
use Forwext\Core\Health\WritableDirectoryHealthCheck;
use Forwext\Core\Install\CoreMigrationRegistry;
use Forwext\Core\Infrastructure\SystemClock;
use Forwext\Core\Lock\FileLockManager;
use Forwext\Core\Migration\FileInstalledVersionStore;
use Forwext\Core\Migration\InstallUpgradeEngine;
use Forwext\Core\Migration\MigrationEngine;
use Forwext\Core\Migration\MySqlMigrationHistoryStore;
use Forwext\Core\Http\Canonical\CanonicalUrl;
use Forwext\Core\Http\Health\HealthHandler;
use Forwext\Core\Http\HttpMethod;
use Forwext\Core\Http\Security\RateLimit\FileRateLimitStore;
use Forwext\Core\Http\Security\RateLimit\RateLimitMiddleware;
use Forwext\Core\Http\Security\RateLimit\RateLimitPolicy;
use Forwext\Core\Http\Middleware\CallableRequestHandler;
use Forwext\Core\Http\Proxy\CidrSet;
use Forwext\Core\Http\Proxy\TrustedProxyResolver;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Http\Security\Csrf\CsrfMiddleware;
use Forwext\Core\Http\Security\Csrf\CsrfTokenManager;
use Forwext\Core\Mail\DisabledMailTransport;
use Forwext\Core\Mail\MailTransport;
use Forwext\Core\Mail\NativePhpMailTransport;
use Forwext\Core\Mail\NativeSmtpTransport;
use Forwext\Core\Marketplace\DatabaseMarketplaceRepository;
use Forwext\Core\Module\FirstParty\DatabaseFirstPartyModuleRepository;
use Forwext\Core\Module\FirstParty\FirstPartyModuleConditionalMiddleware;
use Forwext\Core\Module\FirstParty\FirstPartyModuleDataPurger;
use Forwext\Core\Module\FirstParty\FirstPartyModuleRegistry;
use Forwext\Core\Module\FirstParty\FirstPartyModuleRouteMiddleware;
use Forwext\Core\Module\FirstParty\FirstPartyModuleService;
use Forwext\Core\Marketplace\DatabaseMarketplaceExternalSaleRepository;
use Forwext\Core\Marketplace\DatabaseMarketplacePurchaseRepository;
use Forwext\Core\Marketplace\Delivery\DatabaseMarketplaceDeliveryRepository;
use Forwext\Core\Marketplace\Delivery\MarketplaceDeliverySecretProtector;
use Forwext\Core\Marketplace\Delivery\MarketplaceDeliveryService;
use Forwext\Core\Marketplace\MarketplaceExternalSaleService;
use Forwext\Core\Marketplace\MarketplaceExternalSaleUrlPolicy;
use Forwext\Core\Marketplace\MarketplacePurchaseNotifier;
use Forwext\Core\Marketplace\MarketplacePurchaseService;
use Forwext\Core\Marketplace\MarketplaceSellerLedgerService;
use Forwext\Core\Marketplace\MarketplaceSellerPayoutService;
use Forwext\Core\Marketplace\MarketplaceService;
use Forwext\Core\Marketplace\MarketplaceMediaService;
use Forwext\Core\Marketplace\Search\MarketplaceSearchAccessScopeProvider;
use Forwext\Core\Notification\DatabaseNotificationRepository;
use Forwext\Core\Notification\NotificationDispatcher;
use Forwext\Core\Notification\NotificationInboxService;
use Forwext\Core\Notification\NotificationRegistry;
use Forwext\Core\Notification\Realtime\DatabaseNotificationRealtimeReader;
use Forwext\Core\Notification\Realtime\NotificationRealtimeService;
use Forwext\Core\Notification\Sound\DatabaseNotificationSoundRepository;
use Forwext\Core\Notification\Sound\EngineNotificationSoundPermissionResolver;
use Forwext\Core\Notification\Sound\NotificationSoundCatalog;
use Forwext\Core\Notification\Sound\NotificationSoundService;
use Forwext\Core\Moderation\Discipline\DatabaseDisciplineAuthenticationAvailability;
use Forwext\Core\Moderation\Discipline\DatabaseDisciplineRepository;
use Forwext\Core\Payment\DatabasePaymentRepository;
use Forwext\Core\Payment\PaymentProviderRegistry;
use Forwext\Core\Payment\IyzicoCheckoutProvider;
use Forwext\Core\Payment\PayPalCheckoutProvider;
use Forwext\Core\Payment\PayTrCheckoutProvider;
use Forwext\Core\Payment\WalletLedgerService;
use Forwext\Core\Payment\WalletTopUpService;
use Forwext\Core\Payment\StripeCheckoutProvider;
use Forwext\Core\Payment\PaymentService;
use Forwext\Core\Payment\PaymentReconciliationReportService;
use Forwext\Core\CommunityGroup\DatabaseCommunityGroupRepository;
use Forwext\Core\CommunityGroup\DatabaseCommunityGroupEventRepository;
use Forwext\Core\CommunityGroup\DatabaseCommunityGroupDiscussionRepository;
use Forwext\Core\CommunityGroup\CommunityGroupEventService;
use Forwext\Core\CommunityGroup\CommunityGroupDiscussionService;
use Forwext\Core\CommunityGroup\CommunityGroupService;
use Forwext\Core\CommunityGroup\CommunityGroupCoverService;
use Forwext\Core\Portfolio\DatabasePortfolioRepository;
use Forwext\Core\Portfolio\PortfolioMediaService;
use Forwext\Core\Portfolio\PortfolioService;
use Forwext\Core\Portfolio\Search\PortfolioSearchAccessScopeProvider;
use Forwext\Core\Presence\DatabasePresenceRepository;
use Forwext\Core\Presence\PresenceService;
use Forwext\Core\Profile\Activity\ActivityFeedService;
use Forwext\Core\Profile\Activity\ActivityFeedType;
use Forwext\Core\Realtime\DatabaseRealtimeMessageStore;
use Forwext\Core\Realtime\PollingRealtimeTransport;
use Forwext\Core\Realtime\RealtimeMode;
use Forwext\Core\Profile\Activity\DatabaseActivityFeedRepository;
use Forwext\Core\Profile\Activity\DatabaseProfileActivityRepository;
use Forwext\Core\Profile\Activity\ProfileActivityService;
use Forwext\Core\Profile\DatabaseProfileStore;
use Forwext\Core\Profile\Content\DatabaseUserForumContentReader;
use Forwext\Core\Profile\Music\DatabaseProfileMusicStore;
use Forwext\Core\Profile\Music\EngineProfileMusicPermissionResolver;
use Forwext\Core\Profile\Music\ProfileMusicExternalPolicy;
use Forwext\Core\Profile\Music\ProfileMusicService;
use Forwext\Core\Profile\OwnerSafeProfileAccessPolicy;
use Forwext\Core\Profile\ProfileDirectoryReader;
use Forwext\Core\Profile\MemberRankingReader;
use Forwext\Core\Profile\ProfileMediaKind;
use Forwext\Core\Profile\ProfileMediaService;
use Forwext\Core\Profile\ProfileService;
use Forwext\Core\Profile\Url\DatabaseProfileUrlStore;
use Forwext\Core\Profile\Url\EngineProfileUrlPermissionResolver;
use Forwext\Core\Profile\Url\ProfileSlugPolicy;
use Forwext\Core\Profile\Url\ProfileUrlService;
use Forwext\Core\Promotion\DatabasePromotionMetricProvider;
use Forwext\Core\Promotion\DatabasePromotionRepository;
use Forwext\Core\Promotion\PromotionService;
use Forwext\Core\Queue\DatabaseQueueDriver;
use Forwext\Core\Scheduler\DatabaseSchedulerClaimStore;
use Forwext\Core\Referral\DatabaseReferralRepository;
use Forwext\Core\Referral\ReferralNotifier;
use Forwext\Core\Referral\ReferralService;
use Forwext\Core\Reward\DatabaseRewardRepository;
use Forwext\Core\Reward\DatabaseRoleRewardProvider;
use Forwext\Core\Reward\DatabaseSecondaryGroupRewardProvider;
use Forwext\Core\Reward\RewardProviderRegistry;
use Forwext\Core\Reward\RewardService;
use Forwext\Core\Registration\Captcha\CloudflareTurnstileVerifier;
use Forwext\Core\Registration\Captcha\NativeTurnstileTransport;
use Forwext\Core\Registration\DatabaseEmailVerificationTokenStore;
use Forwext\Core\Registration\DatabaseLegalAcceptanceStore;
use Forwext\Core\Registration\DatabaseRegistrationInviteStore;
use Forwext\Core\Registration\DatabaseRegistrationRateLimiter;
use Forwext\Core\Registration\DatabaseRegistrationAccessProvisioner;
use Forwext\Core\Registration\DomainSetDisposableEmailChecker;
use Forwext\Core\Registration\EmailVerificationService;
use Forwext\Core\Registration\LegalDocumentRequirement;
use Forwext\Core\Registration\RegistrationFingerprint;
use Forwext\Core\Registration\RegistrationMode;
use Forwext\Core\Registration\RegistrationPolicy;
use Forwext\Core\Registration\RegistrationService;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Routing\RuntimeCanonicalUrlResolver;
use Forwext\Core\Routing\PathTemplate;
use Forwext\Core\Routing\Route;
use Forwext\Core\Routing\RouteCollection;
use Forwext\Core\Routing\Router;
use Forwext\Core\Security\Secret\EncryptedFileSecretStore;
use Forwext\Core\Security\Secret\EnvironmentOrFileSecretKeyProvider;
use Forwext\Core\Security\Secret\RuntimeSecretBootstrapper;
use Forwext\Core\Security\Secret\SecretCipher;
use Forwext\Core\Security\Secret\SecretKey;
use Forwext\Core\Security\Secret\SecretStore;
use Forwext\Core\Search\Access\ForumSearchAccessScopeProvider;
use Forwext\Core\Search\Access\PublicSearchAccessScopeProvider;
use Forwext\Core\Search\Discovery\DatabaseThreadDiscoveryRepository;
use Forwext\Core\Search\Discovery\ThreadDiscoveryService;
use Forwext\Core\Search\Lifecycle\CoreSearchContentSources;
use Forwext\Core\Search\Lifecycle\DatabaseSearchIndexChangeStore;
use Forwext\Core\Search\Lifecycle\SearchIndexLifecycleService;
use Forwext\Core\Search\Lifecycle\SearchIndexWorker;
use Forwext\Core\Search\NativeDatabaseSearchDriver;
use Forwext\Core\Search\ResilientSearchDriver;
use Forwext\Core\Search\PermissionAwareSearchService;
use Forwext\Core\Search\Saved\SavedSearchQueryRegistry;
use Forwext\Core\Session\DatabaseSessionStore;
use Forwext\Core\Session\FileSessionStore;
use Forwext\Core\Session\SessionStore;
use Forwext\Core\Social\Interaction\DatabaseSocialInteractionRepository;
use Forwext\Core\Social\Interaction\DatabaseSocialRelationshipReader;
use Forwext\Core\Social\Interaction\SocialInteractionService;
use Forwext\Core\Storage\LocalStorageDriver;
use Forwext\Core\Support\Conversation\DatabaseSupportConversationRepository;
use Forwext\Core\Support\Conversation\NotificationSupportTicketNotifier;
use Forwext\Core\Support\Intake\AccountSupportContextResolver;
use Forwext\Core\Support\Intake\DatabaseSupportSubmissionRateLimiter;
use Forwext\Core\Support\Intake\DatabaseSupportTicketIntakeRepository;
use Forwext\Core\Support\Intake\MarketplaceSupportContextResolver;
use Forwext\Core\Support\Intake\MarketplaceOrderSupportContextResolver;
use Forwext\Core\Support\Intake\SupportContextRegistry;
use Forwext\Core\Support\Intake\ThreadSupportContextResolver;
use Forwext\Core\Support\Reporting\DatabaseSupportReportingRepository;
use Forwext\Core\Support\Ticket\DatabaseSupportTicketRepository;
use Forwext\Core\Subscription\DatabaseSubscriptionRepository;
use Forwext\Core\Subscription\SubscriptionService;
use Forwext\Core\Store\ForumStoreService;
use Forwext\Core\Trophy\DatabaseTrophyMetricProvider;
use Forwext\Core\Trophy\DatabaseTrophyRepository;
use Forwext\Core\Trophy\TrophyService;
use Forwext\Core\Ui\Appearance\Guide\AppearanceGuideService;
use Forwext\Core\Ui\Layout\Builder\DatabaseLayoutBuilderRepository;
use Forwext\Core\Ui\Layout\Builder\LayoutBuilderService;
use Forwext\Core\Ui\Layout\UiSlotRegistry;
use Forwext\Core\Ui\Navigation\NavigationRuntime;
use Forwext\Core\Ui\Widget\WidgetRegistry;
use Forwext\Core\Ui\Theme\DatabaseThemeRepository;
use Forwext\Core\Ui\Theme\PublishedThemeAssetService;
use Forwext\Core\Ui\Theme\ThemeService;
use Forwext\Core\Ui\Theme\ThemeTemplateCache;
use Forwext\Core\Update\UpdateCoordinator;
use Forwext\Core\Update\UpdateFileTransaction;
use Forwext\Core\Update\UpdateMaintenanceLock;
use Forwext\Core\Update\UpdatePackageInspector;
use Forwext\Core\Update\UpdateRuntimeRebuildService;
use Forwext\Core\Webhook\DatabaseWebhookRepository;
use Forwext\Core\Webhook\PinnedHttpsWebhookTransport;
use Forwext\Core\Webhook\WebhookDeliveryJobHandler;
use Forwext\Core\Webhook\WebhookDestinationPolicy;
use Forwext\Core\Webhook\WebhookPlatformService;
use Forwext\Core\Webhook\WebhookSecretManager;
use Forwext\Core\Webhook\WebhookWorker;
use Forwext\Core\Trophy\TrophyNotifier;
use RuntimeException;
use Throwable;

final readonly class WebApplicationFactory
{
    public function __construct(
        private string $projectRoot,
        private ?PaymentProviderRegistry $paymentProviders=null,
    ){
        if ($projectRoot === '') throw new RuntimeException('Project root cannot be empty.');
    }

    public function create(string $version): Router
    {
        $config = $this->config();
        $navigationItems = $config->get('navigation.items', []);
        NavigationRuntime::configure(
            is_array($navigationItems) && !array_is_list($navigationItems) ? $navigationItems : [],
        );
        $database = $this->database($config);
        $masterKey = $this->masterKey($config);
        $secretStore = new EncryptedFileSecretStore(
            $this->projectPath($config->requireString('security.secret_store_path')),
            new SecretCipher($masterKey),
        );
        (new RuntimeSecretBootstrapper($secretStore, $masterKey))->ensure();
        $runtime = new AdvancedRuntimeFactory($config, $database, $secretStore, $this->projectRoot);
        $authorizer = $this->permissionAuthorizer($database);
        $users = new DatabaseUserRepository($database);
        $discipline = new DatabaseDisciplineRepository($database);
        $profileStore = new DatabaseProfileStore($database);
        $accessPolicy = new OwnerSafeProfileAccessPolicy();
        $profileService = new ProfileService($profileStore, $accessPolicy);
        $credentials = new DatabaseCredentialStore($database);
        $authenticationAvailability = new DatabaseDisciplineAuthenticationAvailability($database);
        $authFingerprints = new AuthenticationFingerprint(
            $secretStore,
            $config->requireString('authentication.fingerprint_secret_name'),
        );
        $authDevices = new DatabaseDeviceRepository($database);
        $authSessionIndex = new DatabaseAuthSessionIndex($database);
        $sessions = new AuthSessionManager(
            $runtime->sessionStore(),
            $credentials,
            $config->requireInt('authentication.session.ttl_seconds'),
            index: $authSessionIndex,
        );
        $disciplineAccountViewerResolver = new AuthSessionProfileViewerResolver(
            $sessions,
            $users,
            $config->requireString('authentication.session.cookie_name'),
        );
        $viewerResolver = new AuthSessionProfileViewerResolver(
            $sessions,
            $users,
            $config->requireString('authentication.session.cookie_name'),
            $authenticationAvailability,
        );
        $passwordHasher = new NativePasswordHasher(new PasswordHashPolicy(
            $config->requireInt('authentication.password.minimum_characters'),
            $config->requireInt('authentication.password.maximum_bytes'),
            $config->requireInt('authentication.password.argon_memory_cost'),
            $config->requireInt('authentication.password.argon_time_cost'),
            $config->requireInt('authentication.password.argon_threads'),
            $config->requireInt('authentication.password.bcrypt_fallback_cost'),
        ));
        $rememberTokens = new RememberTokenService(
            $database,
            $credentials,
            $config->requireInt('authentication.remember.ttl_seconds'),
        );
        $trustedDevices = new TrustedDeviceService(
            $database,
            $config->requireInt('mfa.trusted_device_ttl_seconds'),
        );
        $mfaChallenges = new MfaChallengeStore(
            $database,
            $config->requireInt('mfa.challenge_ttl_seconds'),
        );
        $mailTransport = $this->mailTransport($config, $secretStore);
        $mfaEmailPepper = hash_hmac('sha256', 'forwext:mfa-email-code:v1', $masterKey->bytesForCrypto(), true);
        $mfaEmailCodes = new DatabaseMfaEmailCodeService(
            $database,
            $mailTransport,
            $mfaEmailPepper,
            $config->requireString('site.name'),
        );
        $duoClientId = $config->get('mfa.duo.client_id');
        $duoApiHost = $config->get('mfa.duo.api_host');
        $duoSecret = $secretStore->get('mfa.duo.client_secret');
        $duoCanonicalParts = parse_url(RuntimeCanonicalUrlResolver::resolve($config->requireString('routing.canonical_url')));
        $duoEnabled = $config->get('mfa.duo.enabled', false) === true
            && is_string($duoClientId) && $duoClientId !== ''
            && is_string($duoApiHost) && $duoApiHost !== ''
            && is_string($duoSecret) && $duoSecret !== ''
            && is_array($duoCanonicalParts) && ($duoCanonicalParts['scheme'] ?? null) === 'https'
            && is_string($duoCanonicalParts['host'] ?? null);
        $duoClient = null;
        if ($duoEnabled) {
            $duoBasePath = $this->basePath($config);
            $duoOrigin = 'https://' . $duoCanonicalParts['host']
                . (isset($duoCanonicalParts['port']) ? ':' . $duoCanonicalParts['port'] : '');
            $duoCallbackUrl = $duoOrigin . $duoBasePath->prepend('/mfa/duo/callback');
            $duoClient = new DuoUniversalPromptClient($duoClientId, $duoSecret, $duoApiHost, $duoCallbackUrl);
        }
        $mfaFactorAvailability = new MfaFactorAvailability($database, $mfaEmailCodes, $duoEnabled);
        $mfaLoginGate = new DatabaseMfaLoginGate(
            new DatabaseMfaPolicyResolver(
                $database,
                new DatabaseMfaUserGroupProvider(new DatabaseUserAccessAssignmentProvider($database)),
            ),
            $mfaFactorAvailability,
            $trustedDevices,
            $mfaChallenges,
            $mfaEmailCodes,
        );
        $loginHistory = new DatabaseLoginHistoryRecorder($database);
        $canonicalUrl = RuntimeCanonicalUrlResolver::resolve(
            $config->requireString('routing.canonical_url'),
        );
        $canonicalHost = parse_url($canonicalUrl, PHP_URL_HOST);
        if (!is_string($canonicalHost) || trim($canonicalHost) === '') {
            throw new RuntimeException('Canonical URL host is required for WebAuthn composition.');
        }
        $configuredRpId = $config->get('mfa.webauthn.rp_id');
        $configuredWebAuthnHost = $config->get('mfa.webauthn.host');
        $rpId = is_string($configuredRpId) && trim($configuredRpId) !== ''
            ? trim($configuredRpId)
            : $canonicalHost;
        $webAuthnHost = $canonicalHost;
        if (is_string($configuredWebAuthnHost) && trim($configuredWebAuthnHost) !== '') {
            $configuredWebAuthnHost = trim($configuredWebAuthnHost);
            $parsedWebAuthnHost = parse_url($configuredWebAuthnHost, PHP_URL_HOST);
            $webAuthnHost = is_string($parsedWebAuthnHost) && $parsedWebAuthnHost !== ''
                ? $parsedWebAuthnHost
                : $configuredWebAuthnHost;
        }
        $totp = new DatabaseTotpService(
            $database,
            new SecretCipher($masterKey),
            $config->requireString('mfa.totp.issuer'),
            $config->requireInt('mfa.totp.period_seconds'),
            $config->requireInt('mfa.totp.window'),
        );
        $recoveryCodes = new RecoveryCodeService(
            $database,
            $config->requireInt('mfa.recovery_code_count'),
        );
        $passkeys = new DatabasePasskeyService(
            $database,
            new WebAuthnLibEngine(
                $config->requireString('mfa.webauthn.rp_name'),
                $rpId,
                $webAuthnHost,
            ),
            $config->requireInt('mfa.webauthn.ceremony_ttl_seconds'),
        );
        $mfaCompletion = new MfaLoginCompletionService(
            $mfaChallenges,
            $credentials,
            $totp,
            $recoveryCodes,
            $passkeys,
            $sessions,
            $rememberTokens,
            $trustedDevices,
            $loginHistory,
            availability: $mfaFactorAvailability,
            emailCodes: $mfaEmailCodes,
            duo: $duoClient,
            users: $users,
        );
        $mfaEnrollment = new PendingMfaEnrollmentService(
            $mfaChallenges,
            $mfaFactorAvailability,
            $totp,
            $recoveryCodes,
            $passkeys,
        );
        $authentication = new AuthenticationService(
            $users,
            $credentials,
            $passwordHasher,
            $authFingerprints,
            new DatabaseAuthenticationRateLimiter($database),
            $authDevices,
            $sessions,
            $rememberTokens,
            $loginHistory,
            $mfaLoginGate,
            $config->requireInt('authentication.login_rate_limit.identity_attempts'),
            $config->requireInt('authentication.login_rate_limit.network_attempts'),
            $config->requireInt('authentication.login_rate_limit.window_seconds'),
            availability: $authenticationAvailability,
        );

        $oauthConfig = $config->get('oauth', []);
        if (!is_array($oauthConfig)) {
            throw new RuntimeException('OAuth configuration must be an array.');
        }
        $oauthRegistry = OAuthProviderRegistryFactory::fromConfig($oauthConfig);
        $oauthAccounts = new DatabaseConnectedAccountStore($database);
        $discordRoleSync = new DiscordRoleSyncService(
            $config,
            $database,
            $oauthAccounts,
            $secretStore,
            new DiscordBotApiClient(),
        );
        $oauthService = new OAuthConnectedAccountService(
            $oauthRegistry,
            new NativeOAuthHttpClient(
                $config->requireInt('oauth.http_timeout_seconds'),
                $config->requireInt('oauth.maximum_response_bytes'),
            ),
            new DatabaseOAuthTransactionStore($database),
            $oauthAccounts,
            $users,
            $credentials,
            $secretStore,
            new SystemClock(),
            $config->requireInt('oauth.transaction_ttl_seconds'),
        );
        $oauthRedirectUris = [];
        $oauthProviderEnabled = [];
        $oauthProviderLabels = [];
        foreach (['google'=>'Google','discord'=>'Discord','github'=>'GitHub','microsoft'=>'Microsoft','twitch'=>'Twitch'] as $providerId => $providerLabel) {
            [, $providerConfig] = $oauthRegistry->resolve($providerId);
            $callback = rtrim($canonicalUrl, '/') . '/oauth/' . $providerId . '/callback';
            $oauthRedirectUris[$providerId] = $callback;
            $enabled = $providerConfig->enabled
                && trim($providerConfig->clientId) !== ''
                && in_array($callback, $providerConfig->redirectUris, true);
            $oauthProviderEnabled[$providerId] = $enabled;
            if ($enabled) {
                $oauthProviderLabels[$providerId] = $providerLabel;
            }
        }

        $authLinkDelivery = new MailAuthLinkDelivery(
            $mailTransport,
            RuntimeCanonicalUrlResolver::resolve($config->requireString('routing.canonical_url')),
            $config->requireString('site.name'),
        );
        $authChallengeTokens = new DatabaseAuthChallengeTokenStore($database);
        $passwordReset = new PasswordResetService(
            $database,
            $credentials,
            $passwordHasher,
            $authChallengeTokens,
            $rememberTokens,
            $config->requireInt('authentication.password_reset.ttl_seconds'),
        );
        $registrationPolicy = $this->registrationPolicy($config);
        $turnstileProvider = $config->requireString('registration.captcha.provider');
        if ($registrationPolicy->captchaRequired && $turnstileProvider !== 'turnstile') {
            throw new RuntimeException('Only the first-party Turnstile registration challenge is currently supported.');
        }
        $turnstileHostname = $config->get('registration.captcha.expected_hostname');
        if ($turnstileHostname !== null && !is_string($turnstileHostname)) {
            throw new RuntimeException('Registration Turnstile hostname must be a string or null.');
        }
        $disposableDomains = $config->get('registration.disposable_email_domains', []);
        if (!is_array($disposableDomains)) {
            throw new RuntimeException('Registration disposable-email domain list must be an array.');
        }
        $normalizedDisposableDomains = [];
        foreach ($disposableDomains as $domain) {
            if (!is_string($domain)) {
                throw new RuntimeException('Registration disposable-email domains must be strings.');
            }
            $normalizedDisposableDomains[] = $domain;
        }
        $verificationTokens = new DatabaseEmailVerificationTokenStore($database);
        $registration = new RegistrationService(
            $database,
            $users,
            $registrationPolicy,
            new CloudflareTurnstileVerifier(
                $secretStore,
                new NativeTurnstileTransport(),
                $config->requireString('registration.captcha.secret_name'),
                $turnstileHostname,
                $config->requireString('registration.captcha.expected_action'),
            ),
            new DomainSetDisposableEmailChecker($normalizedDisposableDomains),
            new DatabaseRegistrationRateLimiter($database),
            new RegistrationFingerprint(
                $secretStore,
                $config->requireString('registration.rate_limit.fingerprint_secret_name'),
            ),
            new DatabaseRegistrationInviteStore($database),
            new DatabaseLegalAcceptanceStore($database),
            $verificationTokens,
            new PasswordCredentialProvisioner($credentials, $passwordHasher),
            new DatabaseRegistrationAccessProvisioner($database),
        );
        $registrationAccess = new DatabaseRegistrationAccessProvisioner($database);
        $emailVerification = new EmailVerificationService($database, $users, $verificationTokens, $registrationAccess);
        $storage = $runtime->storageDriver();
        $firstPartyModuleRegistry = FirstPartyModuleRegistry::withCoreDefaults();
        $firstPartyModuleRepository = new DatabaseFirstPartyModuleRepository($database);
        $firstPartyModuleService = new FirstPartyModuleService(
            $database,
            $firstPartyModuleRegistry,
            $firstPartyModuleRepository,
            new FirstPartyModuleDataPurger($database, $firstPartyModuleRepository, $storage),
            $authorizer,
            new CoreAuditRecorder($database, new DatabaseAuditEventStore($database)),
            $registrationAccess,
            $discordRoleSync,
        );
        $firstPartyModuleRouteMiddleware = new FirstPartyModuleRouteMiddleware(
            $firstPartyModuleRegistry,
            $firstPartyModuleRepository,
        );
        $mediaService = new ProfileMediaService($profileStore, $storage, $accessPolicy);
        $musicService = new ProfileMusicService(
            new DatabaseProfileMusicStore($database),
            $storage,
            $profileService,
            $accessPolicy,
            new EngineProfileMusicPermissionResolver($authorizer),
            $this->externalMusicPolicy($config),
            $config->requireInt('profile_music.upload_max_bytes'),
            $config->requireInt('profile_music.default_volume'),
        );
        $profileUrlService = new ProfileUrlService(
            new DatabaseProfileUrlStore($database),
            $accessPolicy,
            new EngineProfileUrlPermissionResolver($authorizer),
            new ProfileSlugPolicy($this->profileUrlReservedNames($config)),
            $config->requireInt('profile_url.minimum_change_interval_seconds'),
            $config->requireInt('profile_url.change_window_seconds'),
            $config->requireInt('profile_url.maximum_changes_per_window'),
        );
        $basePath = $this->basePath($config);
        $mfaEnrollmentHandler = new MfaEnrollmentHandler(
            $mfaEnrollment,
            $mfaCompletion,
            $mfaChallenges,
            $users,
            $basePath,
            $config->requireString('authentication.session.cookie_name'),
            $config->requireInt('authentication.session.ttl_seconds'),
        );
        $oauthStartHandler = new OAuthStartHandler(
            $oauthService,
            $viewerResolver,
            $basePath,
            $oauthRedirectUris,
        );
        $oauthCallbackHandler = new OAuthCallbackHandler(
            $oauthService,
            $credentials,
            $authenticationAvailability,
            $authFingerprints,
            $authDevices,
            $mfaLoginGate,
            $mfaCompletion,
            $loginHistory,
            $sessions,
            $viewerResolver,
            $this->trustedProxyResolver($config),
            $basePath,
            $config->requireString('authentication.session.cookie_name'),
            $config->requireInt('authentication.session.ttl_seconds'),
            $oauthRedirectUris,
            $discordRoleSync,
        );
        $accountSecurityHandler = new AccountSecurityHandler(
            $oauthService,
            $oauthAccounts,
            $viewerResolver,
            $basePath,
            $oauthProviderEnabled,
            $discordRoleSync,
        );
        $turnstileSiteKey = $config->get('registration.captcha.site_key');
        if ($turnstileSiteKey !== null && !is_string($turnstileSiteKey)) {
            throw new RuntimeException('Registration Turnstile site key must be a string or null.');
        }
        $registerHandler = new RegisterHandler(
            $registration,
            $registrationPolicy,
            $viewerResolver,
            $this->trustedProxyResolver($config),
            $basePath,
            $config->requireString('site.default_locale'),
            $config->requireString('site.timezone'),
            $authLinkDelivery,
            $turnstileSiteKey,
            $config->requireString('registration.captcha.expected_action'),
        );
        $emailVerificationHandler = new EmailVerificationHandler($emailVerification, $basePath);
        $passwordResetRequestHandler = new PasswordResetRequestHandler(
            $users,
            $passwordReset,
            $authLinkDelivery,
            $viewerResolver,
            $basePath,
        );
        $passwordResetHandler = new PasswordResetHandler($passwordReset, $viewerResolver, $basePath);
        $loginHandler = new LoginHandler(
            $authentication,
            $viewerResolver,
            $this->trustedProxyResolver($config),
            $basePath,
            $config->requireString('authentication.session.cookie_name'),
            $config->requireInt('authentication.session.ttl_seconds'),
            $mfaCompletion,
            $oauthProviderLabels,
        );
        $logoutHandler = new LogoutHandler(
            $sessions,
            $basePath,
            $config->requireString('authentication.session.cookie_name'),
        );
        $editorLinks = new SafeEditorLinkPolicy();
        $editorPreview = new EditorPreviewService(
            new BbCodeRenderer(
                $editorLinks,
                new UserMentionResolver($users, $basePath),
                new SafeLinkEmbedResolver($editorLinks),
                $basePath,
            ),
            new EditorLimits(),
        );
        $mentionSuggestions = new DatabaseMentionSuggestionProvider($database);
        $posts = new DatabasePostRepository($database);
        $threadTypes = ThreadTypeRegistry::withCoreDefaults();
        $threads = new DatabaseThreadRepository($database, $threadTypes);
        $analytics = new AnalyticsEventRecorder(
            AnalyticsEventRegistry::withCoreDefaults(),
            new DatabaseAnalyticsRepository($database),
            new AnalyticsPrivacyHasher($this->analyticsPrivacyKey($config)),
        );
        $analyticsAccess = new AnalyticsAccessService($authorizer);
        $analyticsAudit = new CoreAuditRecorder($database, new DatabaseAuditEventStore($database));
        $forumAnalytics = new ForumAnalyticsService(
            new DatabaseForumAnalyticsRepository($database),
            $analyticsAccess,
        );
        $searchAnalytics = new SearchAnalyticsService(
            $analytics,
            new DatabaseSearchTermAnalyticsRepository($database),
            new SearchTermPolicy(),
            $this->searchAnalyticsKey($config),
        );
        $contentEngagement = new ContentEngagementService(
            new DatabaseContentEngagementRepository($database),
            $analyticsAccess,
        );
        $operationsAnalytics = new OperationsAnalyticsService(
            new DatabaseOperationsAnalyticsRepository($database),
            $analyticsAccess,
        );
        $commerceAnalytics = new CommerceAnalyticsService(
            new DatabaseCommerceAnalyticsRepository($database),
            $analyticsAccess,
        );
        $analyticsReports = new AnalyticsReportService(
            new DatabaseAnalyticsReportRepository($database),
            $analyticsAccess,
            $analyticsAudit,
        );
        $adminInformation = new AdminInformationArchitectureService(
            AdminNavigationRegistry::withCoreDefaults($authorizer),
            new DatabaseAdminNavigationPreferenceRepository($database),
            new AdminActionQueueService($database, $authorizer),
            $authorizer,
        );
        $generatedConfig = new GeneratedConfigStore($this->projectRoot . '/config/generated.php');
        $publicNavigation = new PublicNavigationService(
            $generatedConfig,
            $authorizer,
            new CoreAuditRecorder($database, new DatabaseAuditEventStore($database)),
        );
        $systemIntegrations = new SystemIntegrationService(
            SystemIntegrationCatalog::coreDefaults(),
            $config,
            $generatedConfig,
            $secretStore,
            $authorizer,
            new CoreAuditRecorder($database, new DatabaseAuditEventStore($database)),
        );
        $systemHealth = new HealthService([
            new RuntimeEnvironmentHealthCheck(),
            new DatabaseConnectivityHealthCheck($database),
            new WritableDirectoryHealthCheck('storage', $this->projectRoot . '/storage'),
            new WritableDirectoryHealthCheck('config', $this->projectRoot . '/config'),
        ]);
        $systemBackups = new SystemBackupService(
            $database,
            $this->projectPath($config->requireString('operations.backup_path')),
            $config->requireInt('operations.backup_chunk_rows'),
        );
        $installedVersions = new FileInstalledVersionStore(
            $this->projectRoot . '/storage/install/installed-version.json',
        );
        $updateSearchSources = CoreSearchContentSources::create($database);
        $updateSearch = new SearchIndexLifecycleService(
            new NativeDatabaseSearchDriver($database),
            $updateSearchSources,
            new DatabaseSearchIndexChangeStore($database),
        );
        $updateRebuilds = (new UpdateRuntimeRebuildService(
            $this->projectPath($config->requireString('cache.path')),
            $updateSearch,
            $updateSearchSources,
        ))->registry();
        $systemUpdater = new UpdateCoordinator(
            new UpdatePackageInspector(),
            $installedVersions,
            new FileLockManager($this->projectRoot . '/storage/locks'),
            new UpdateMaintenanceLock($this->projectRoot . '/storage/update/maintenance.json'),
            $systemBackups,
            new UpdateFileTransaction(
                $this->projectRoot,
                $this->projectRoot . '/storage/backups/update-files',
            ),
            new InstallUpgradeEngine(
                new MigrationEngine($database, new MySqlMigrationHistoryStore($database)),
                $installedVersions,
            ),
            $updateRebuilds,
            $systemHealth,
            static fn (): array => CoreMigrationRegistry::all(),
        );
        $systemOperations = new SystemOperationsService(
            $database,
            $config,
            $generatedConfig,
            $systemHealth,
            new CapabilityResolver(databaseProbe: new DatabaseServerCapabilityProbe($database)),
            new SystemLogReader($this->projectPath($config->requireString('logging.path'))),
            $systemBackups,
            SystemMaintenanceSchedulerCatalog::coreDefaults(),
            $runtime->queueDriver(),
            $runtime->schedulerClaimStore(),
            $authorizer,
            new CoreAuditRecorder($database, new DatabaseAuditEventStore($database)),
            $this->projectPath($config->requireString('cache.path')),
            $systemUpdater,
        );
        $appearanceGuide = new AppearanceGuideService($authorizer);
        $layoutSlots = UiSlotRegistry::withCoreDefaults();
        $layoutWidgets = WidgetRegistry::withCoreDefaults($layoutSlots);
        $layoutBuilder = new LayoutBuilderService(
            new DatabaseLayoutBuilderRepository($database),
            $authorizer,
            new CoreAuditRecorder($database, new DatabaseAuditEventStore($database)),
            $layoutSlots,
            $layoutWidgets,
        );
        $themeRepository = new DatabaseThemeRepository($database);
        $themeTemplateCache = new ThemeTemplateCache($this->projectRoot . '/storage/cache/themes');
        $themeService = new ThemeService(
            $themeRepository,
            $authorizer,
            new CoreAuditRecorder($database, new DatabaseAuditEventStore($database)),
            $themeTemplateCache,
        );
        $themeAssets = new PublishedThemeAssetService($themeRepository, $themeTemplateCache);
        $advertisingRepository = new DatabaseAdvertisingRepository($database);
        $advertising = new AdvertisingService(
            $database,
            $advertisingRepository,
            $authorizer,
            new CoreAuditRecorder($database, new DatabaseAuditEventStore($database)),
            $this->advertisingFrequencyKey($config),
        );
        $nodes = new DatabaseForumNodeRepository($database);
        $forumScopeProvider = new ForumSearchAccessScopeProvider($nodes, $authorizer);
        $presence = new PresenceService(new DatabasePresenceRepository($database));
        $presenceGuard = new PresenceRequestGuard(new CanonicalUrl(
            RuntimeCanonicalUrlResolver::resolve($config->requireString('routing.canonical_url')),
        ));
        $forumStats = new ForumStatsService($database, $forumScopeProvider);
        $forumPublicReader = new DatabaseForumPublicReader($database);
        $tagSeoContent = new DatabaseTagSeoContentRepository($database);
        $tagDiscoveryHandler = new TagDiscoveryHandler($nodes, $forumPublicReader, $basePath, $tagSeoContent);
        $discussionState = new DatabaseDiscussionStateRepository($database);
        $forumIndexHandler = new ForumIndexHandler(
            $nodes,
            $forumPublicReader,
            $viewerResolver,
            $authorizer,
            $presence,
            $basePath,
            new MemberRankingReader($database),
        );
        $forumViewHandler = new ForumViewHandler(
            $nodes,
            $forumPublicReader,
            $discussionState,
            $viewerResolver,
            $authorizer,
            $basePath,
            $users,
        );
        $adminCommunity = new AdminCommunityService(
            $database,
            $users,
            new DatabaseUserAccessAssignmentProvider($database),
            new PermissionAnalyzer(new PermissionEngine(new DatabasePermissionRuleRepository($database))),
            new DatabaseRoleAppearanceRepository($database),
            $nodes,
            $authorizer,
            new CoreAuditRecorder($database, new DatabaseAuditEventStore($database)),
            $registrationAccess,
        );
        $searchChanges = new DatabaseSearchIndexChangeStore($database);
        $contentGovernanceAudit = new CoreAuditRecorder($database, new DatabaseAuditEventStore($database));
        $spellcheck = new SpellcheckService(
            new SpellcheckProviderRegistry([new TurkishSpellcheckProvider()]),
            new DatabaseSpellcheckDictionaryRepository($database),
            new AuthorizerSpellcheckPermissionResolver($authorizer),
            $contentGovernanceAudit,
        );
        $contentManagerQueue = $runtime->queueDriver();
        $contentManagerRepository = new DatabaseContentManagerRepository($database);
        $contentManagerOperations = new DatabaseContentManagerOperationRepository($database);
        $contentManagerPipeline = ForumContentPipelineFactory::create(
            $database,
            $searchChanges,
            spellcheck: $spellcheck,
        );
        $contentManagerModeration = new DatabaseContentModerationRepository(
            $database,
            new DatabaseModerationAuditStore($database),
        );
        $contentManagerProcessor = new ContentManagerOperationProcessor(
            $contentManagerOperations,
            $contentManagerRepository,
            $contentManagerModeration,
            $searchChanges,
            $contentManagerPipeline,
            $authorizer,
        );
        $contentManager = new ContentManagerService(
            $contentManagerRepository,
            $contentManagerOperations,
            $nodes,
            $authorizer,
            $contentManagerQueue,
            $contentGovernanceAudit,
        );
        $freshnessRepository = new DatabaseThreadFreshnessRepository($database);
        $freshnessNotificationRegistry = new NotificationRegistry();
        ThreadFreshnessNotifier::registerDefinitions($freshnessNotificationRegistry);
        $freshnessNotifier = new ThreadFreshnessNotifier(new NotificationDispatcher(
            $freshnessNotificationRegistry,
            new DatabaseNotificationRepository($database),
        ));
        $freshness = new ThreadFreshnessService(
            $freshnessRepository,
            $nodes,
            $authorizer,
            $searchChanges,
            $freshnessNotifier,
            $contentGovernanceAudit,
        );
        $faqRepository = new DatabaseFaqRepository($database);
        $faq = new FaqService(
            $database,
            $faqRepository,
            $authorizer,
            $searchChanges,
        );
        $minecraftServers = new MinecraftServerService(
            new DatabaseMinecraftServerRepository($database),
            $authorizer,
        );
        $faqSupportBridge = new FaqSupportBridgeService(
            $database,
            $faq,
            $faqRepository,
            new DatabaseFaqSupportBridgeRepository($database),
            $authorizer,
        );
        $attachmentQuota = new AttachmentQuotaPolicy();
        $attachmentInspector = new AttachmentInspector(new ImageMetadataSanitizer(), $attachmentQuota);

        $groupRepository = new DatabaseCommunityGroupRepository($database);
        $groups = new CommunityGroupService($groupRepository, $authorizer);
        $groupCovers = new CommunityGroupCoverService($groupRepository, $groups, $storage);
        $groupEvents = new CommunityGroupEventService(
            new DatabaseCommunityGroupEventRepository($database),
            $groups,
            $authorizer,
        );
        $groupDiscussions = new CommunityGroupDiscussionService(
            new DatabaseCommunityGroupDiscussionRepository($database),
            $groups,
        );

        $portfolioRepository = new DatabasePortfolioRepository($database);
        $portfolio = new PortfolioService(
            $database,
            $portfolioRepository,
            $authorizer,
            $contentManagerPipeline,
            $searchChanges,
        );
        $marketplaceRepository = new DatabaseMarketplaceRepository($database);
        $marketplace = new MarketplaceService(
            $database,
            $marketplaceRepository,
            $authorizer,
            new CoreAuditRecorder($database, new DatabaseAuditEventStore($database)),
            $searchChanges,
            $contentManagerPipeline,
        );
        $marketplaceExternalSales = new MarketplaceExternalSaleService(
            new DatabaseMarketplaceExternalSaleRepository($database),
            $marketplace,
            $this->marketplaceExternalSaleUrlPolicy($config),
            new CoreAuditRecorder($database, new DatabaseAuditEventStore($database)),
        );
        $marketplacePurchaseNotifications = new NotificationRegistry();
        MarketplacePurchaseNotifier::registerDefinitions($marketplacePurchaseNotifications);
        $marketplacePurchaseRepository = new DatabaseMarketplacePurchaseRepository($database);
        $marketplaceSellerLedger = new MarketplaceSellerLedgerService($database,$marketplacePurchaseRepository);
        $marketplaceSellerPayouts = new MarketplaceSellerPayoutService(
            $database,$authorizer,new SecretCipher($masterKey),new CoreAuditRecorder($database,new DatabaseAuditEventStore($database)),
        );
        $walletLedger = new WalletLedgerService($database);
        $marketplaceDeliveryRepository = new DatabaseMarketplaceDeliveryRepository($database);
        $marketplaceDelivery = new MarketplaceDeliveryService(
            $database,
            $marketplaceDeliveryRepository,
            $marketplacePurchaseRepository,
            $marketplace,
            $authorizer,
            $storage,
            $attachmentInspector,
            $this->marketplaceDeliverySecretProtector($config),
            new CoreAuditRecorder($database,new DatabaseAuditEventStore($database)),
            $marketplaceSellerLedger,
        );
        $marketplacePurchases = new MarketplacePurchaseService(
            $database,
            $marketplacePurchaseRepository,
            $marketplace,
            new CoreAuditRecorder($database, new DatabaseAuditEventStore($database)),
            new MarketplacePurchaseNotifier(new NotificationDispatcher(
                $marketplacePurchaseNotifications,
                new DatabaseNotificationRepository($database),
            )),
            $marketplaceDelivery,
        );
        $paymentProviderRegistry=$this->paymentProviders??$this->paymentProviderRegistry($config,$secretStore);
        $subscriptionRepository=new DatabaseSubscriptionRepository($database);
        $subscriptionService=new SubscriptionService(
            $database,
            $subscriptionRepository,
            $paymentProviderRegistry,
            $authorizer,
            new CoreAuditRecorder($database,new DatabaseAuditEventStore($database)),
        );
        $forumStore=new ForumStoreService($database,$authorizer,$paymentProviderRegistry,$subscriptionService);
        $paymentRepository=new DatabasePaymentRepository($database);
        $walletTopUps=new WalletTopUpService($database,$paymentRepository,$paymentProviderRegistry,$walletLedger,$authorizer);
        $payments=new PaymentService(
            $database,
            $paymentRepository,
            $paymentProviderRegistry,
            $marketplacePurchaseRepository,
            $authorizer,
            new CoreAuditRecorder($database,new DatabaseAuditEventStore($database)),
            $marketplaceDelivery,
            $marketplaceSellerLedger,
            $walletTopUps,
        );

        $rewardRepository = new DatabaseRewardRepository($database);
        $rewardProviders = new RewardProviderRegistry([
            new DatabaseRoleRewardProvider($database),
            new DatabaseSecondaryGroupRewardProvider($database),
        ]);
        $rewards = new RewardService(
            $database,
            $rewardRepository,
            $rewardProviders,
            $authorizer,
            new CoreAuditRecorder($database, new DatabaseAuditEventStore($database)),
            $discordRoleSync,
        );

        $promotionRepository = new DatabasePromotionRepository($database);
        $promotions = new PromotionService(
            $promotionRepository,
            new DatabasePromotionMetricProvider($database),
            $rewards,
            $authorizer,
            new CoreAuditRecorder($database, new DatabaseAuditEventStore($database)),
            $rewardRepository,
        );

        $referralNotificationRegistry = new NotificationRegistry();
        ReferralNotifier::registerDefinitions($referralNotificationRegistry);
        $referralRepository = new DatabaseReferralRepository($database);
        $referrals = new ReferralService(
            $database,
            $referralRepository,
            $users,
            $authorizer,
            new CoreAuditRecorder($database, new DatabaseAuditEventStore($database)),
            new ReferralNotifier(new NotificationDispatcher(
                $referralNotificationRegistry,
                new DatabaseNotificationRepository($database),
            )),
            $rewards,
        );
        $giveawayRepository = new DatabaseGiveawayRepository($database);
        $giveawayParticipationRepository = new DatabaseGiveawayParticipationRepository($database);
        $giveawayAudit = new CoreAuditRecorder($database, new DatabaseAuditEventStore($database));
        $giveaways = new GiveawayService(
            $database,
            $giveawayRepository,
            $authorizer,
            $giveawayAudit,
            $searchChanges,
        );
        $giveawayParticipation = new GiveawayParticipationService(
            $database,
            $giveawayRepository,
            $giveawayParticipationRepository,
            new DatabaseGiveawayEligibilityContextProvider(
                $database,
                $users,
                new DatabaseUserAccessAssignmentProvider($database),
            ),
            $authorizer,
            $giveawayAudit,
        );
        $easterEggRepository = new DatabaseEasterEggRepository($database);
        $easterEggs = new EasterEggService(
            $database,
            $easterEggRepository,
            $authorizer,
            new CoreAuditRecorder($database, new DatabaseAuditEventStore($database)),
        );
        $easterEggAssignments = new DatabaseUserAccessAssignmentProvider($database);
        $easterEggMiddleware = new EasterEggMiddleware(
            $easterEggs,
            $viewerResolver,
            $easterEggAssignments,
            $basePath,
            new EasterEggRenderer(),
        );
        $moduleEasterEggMiddleware = new FirstPartyModuleConditionalMiddleware(
            'easter-egg',
            $firstPartyModuleRegistry,
            $firstPartyModuleRepository,
            $easterEggMiddleware,
        );

        $advertisingMiddleware = new AdvertisingMiddleware(
            $advertising,
            $viewerResolver,
            new DatabaseUserAccessAssignmentProvider($database),
            $threads,
            new AdvertisingRenderer($basePath),
            $basePath,
            strtolower((string) parse_url(RuntimeCanonicalUrlResolver::resolve($config->requireString('routing.canonical_url')), PHP_URL_SCHEME)) === 'https',
        );
        $moduleAdvertisingMiddleware = new FirstPartyModuleConditionalMiddleware(
            'advertising',
            $firstPartyModuleRegistry,
            $firstPartyModuleRepository,
            $advertisingMiddleware,
        );

        $giveawayFingerprint = new GiveawayFingerprint(
            $secretStore,
            $config->requireString('registration.rate_limit.fingerprint_secret_name'),
        );
        $giveawayNotificationRegistry = new NotificationRegistry();
        GiveawayNotifier::registerDefinitions($giveawayNotificationRegistry);
        $giveawayDraws = new GiveawayDrawService(
            $database,
            $giveawayRepository,
            $giveawayParticipationRepository,
            new DatabaseGiveawayDrawRepository($database),
            $authorizer,
            $giveawayAudit,
            new GiveawayNotifier(new NotificationDispatcher(
                $giveawayNotificationRegistry,
                new DatabaseNotificationRepository($database),
            )),
            new GiveawayDrawAlgorithm(),
            $rewards,
        );
        $trophyRepository = new DatabaseTrophyRepository($database);
        $publicReferenceHandler = new PublicReferenceHandler($trophyRepository, $basePath);
        $trophyNotificationRegistry = new NotificationRegistry();
        TrophyNotifier::registerDefinitions($trophyNotificationRegistry);
        $trophies = new TrophyService(
            $database,
            $trophyRepository,
            new DatabaseTrophyMetricProvider($database),
            $authorizer,
            new CoreAuditRecorder($database, new DatabaseAuditEventStore($database)),
            new TrophyNotifier(new NotificationDispatcher(
                $trophyNotificationRegistry,
                new DatabaseNotificationRepository($database),
            )),
            $rewards,
        );
        $socialRepository = new DatabaseSocialInteractionRepository($database);
        $socialRelationshipReader = new DatabaseSocialRelationshipReader($database);
        $directConversationRepository = new DatabaseDirectConversationRepository($database);
        $profileActivityRepository = new DatabaseProfileActivityRepository($database);
        $profileActivity = new ProfileActivityService(
            $profileActivityRepository,
            $socialRepository,
            $users,
            $authorizer,
        );
        $profileActivityWall = new ProfileActivityWallRenderer(
            $profileActivity,
            $users,
            $basePath,
            new DateTimeZone($config->requireString('site.timezone')),
        );
        $profileForumContent = new DatabaseUserForumContentReader($database, $forumScopeProvider);
        $profilePage = new ProfileViewHandler(
            $users,
            $profileService,
            $accessPolicy,
            $viewerResolver,
            $basePath,
            $musicService,
            $portfolio,
            $trophies,
            $marketplace,
            $socialRepository,
            $profileActivityWall,
            new ProfileDirectoryReader($database),
            $authorizer,
            new ProfileRecentActivityRenderer(
                $profileForumContent,
                $basePath,
                new DateTimeZone($config->requireString('site.timezone')),
            ),
        );
        $searchService = new PermissionAwareSearchService(
            $runtime->searchDriver(),
            $authorizer,
            [
                new PublicSearchAccessScopeProvider(),
                $forumScopeProvider,
                new FaqSearchAccessScopeProvider($authorizer),
                new PortfolioSearchAccessScopeProvider($authorizer),
                new GiveawaySearchAccessScopeProvider($authorizer),
                new MarketplaceSearchAccessScopeProvider($authorizer),
            ],
            new SavedSearchQueryRegistry(),
        );
        $threadDiscovery = new ThreadDiscoveryService(
            new DatabaseThreadDiscoveryRepository($database),
            $authorizer,
            [$forumScopeProvider],
        );
        $quotes = new CrossThreadQuoteService($posts, $threads, $users);
        $linkPreviews = new LinkPreviewService(
            new LinkPreviewUrlPolicy(new NativeHostAddressResolver()),
            new PinnedHttpsLinkPreviewTransport(),
        );

        $socialInteractions = new SocialInteractionService(
            $socialRepository,
            $posts,
            $threads,
            $users,
            $authorizer,
        );
        $activityFeed = new ActivityFeedService(
            new DatabaseActivityFeedRepository($database),
            $profileActivityRepository,
            $profileActivity,
            $socialRepository,
            $authorizer,
        );

        $notificationInbox = new NotificationInboxService(
            new DatabaseNotificationRepository($database),
            $authorizer,
        );
        $notificationSound = new NotificationSoundService(
            new DatabaseNotificationSoundRepository($database),
            new EngineNotificationSoundPermissionResolver($authorizer),
            NotificationSoundCatalog::coreDefaults(),
        );
        $notificationRealtime = new NotificationRealtimeService(
            $runtime->realtimeTransport(),
            new DatabaseNotificationRealtimeReader($database),
            $authorizer,
        );
        $realtimeMode = $this->realtimeMode($config);
        $websocketPath = $this->realtimeWebsocketPath($config);

        $portfolioMedia = new PortfolioMediaService(
            $database,
            $portfolio,
            $portfolioRepository,
            $storage,
            $attachmentInspector,
            $attachmentQuota,
        );
        $marketplaceMedia = new MarketplaceMediaService(
            $database,
            $marketplace,
            $marketplaceRepository,
            $storage,
            $attachmentInspector,
        );
        $bugReports = new DatabaseBugReportRepository($database);
        $bugDiagnostics = new DatabaseBugDiagnosticContextRepository($database);
        $bugIntake = new DatabaseBugReportIntakeRepository($database);
        $bugConversation = new DatabaseBugReportConversationRepository($database);
        $bugStaff = new DatabaseBugStaffRepository($database);
        $bugAudit = new CoreAuditRecorder($database, new DatabaseAuditEventStore($database));
        $bugNotificationRegistry = new NotificationRegistry();
        NotificationBugReportNotifier::registerDefinitions($bugNotificationRegistry);
        $bugNotifier = new NotificationBugReportNotifier(new NotificationDispatcher(
            $bugNotificationRegistry,
            new DatabaseNotificationRepository($database),
        ));
        $browserDeviceClassifier = new BugBrowserDeviceClassifier(
            new AuthenticationFingerprint(
                $secretStore,
                $config->requireString('authentication.fingerprint_secret_name'),
            ),
        );
        $bugDiagnosticCollector = new BugDiagnosticContextCollector($browserDeviceClassifier);
        $analyticsMiddleware = new AnalyticsRequestMiddleware(
            $analytics,
            $viewerResolver,
            $threads,
            $browserDeviceClassifier,
            $config->requireString('authentication.session.cookie_name'),
        );
        $moduleAnalyticsMiddleware = new FirstPartyModuleConditionalMiddleware(
            'analytics',
            $firstPartyModuleRegistry,
            $firstPartyModuleRepository,
            $analyticsMiddleware,
        );
        $attachmentRepository = new DatabaseAttachmentRepository($database, $attachmentQuota);
        $attachmentServices = new AttachmentServiceResolver(
            $attachmentRepository,
            $posts,
            $threads,
            $nodes,
            $storage,
            $attachmentInspector,
            new GdAttachmentThumbnailGenerator($attachmentQuota),
            $attachmentQuota,
            $authorizer,
        );
        $threadSolutions = new DatabaseThreadSolutionRepository($database);
        $forumMetadata = new DatabaseForumMetadataRepository($database);
        $forumMetadataAudit = new CoreAuditRecorder($database, new DatabaseAuditEventStore($database));
        $threadViewHandler = new ThreadViewHandler(
            $threads,
            $nodes,
            $forumPublicReader,
            $discussionState,
            $attachmentRepository,
            $editorPreview,
            $viewerResolver,
            $authorizer,
            $basePath,
            $users,
            $threadSolutions,
            $forumMetadata,
            new ProfileDirectoryReader($database),
        );
        $threadCreateHandler = new ThreadCreateHandler(
            $database,
            $nodes,
            $threads,
            $posts,
            $threadTypes,
            $viewerResolver,
            $authorizer,
            $contentManagerPipeline,
            $attachmentServices,
            $discussionState,
            $forumMetadata,
            $basePath,
            new DiscordForumNotifier($config, $secretStore, new DiscordBotApiClient(), $canonicalUrl, $basePath),
        );
        $threadReplyHandler = new ThreadReplyHandler(
            $nodes,
            $threads,
            $posts,
            $threadTypes,
            $viewerResolver,
            $authorizer,
            $contentManagerPipeline,
            $attachmentServices,
            $basePath,
        );
        $postEditHandler = new PostEditHandler(
            $posts,
            $threads,
            $nodes,
            $viewerResolver,
            $authorizer,
            $contentManagerPipeline,
            $basePath,
            $threadTypes,
        );
        $supportTickets = new DatabaseSupportTicketRepository($database);
        $supportIntake = new DatabaseSupportTicketIntakeRepository($database);
        $supportConversation = new DatabaseSupportConversationRepository($database);
        $supportReporting = new DatabaseSupportReportingRepository($database);
        $supportAudit = new CoreAuditRecorder($database, new DatabaseAuditEventStore($database));
        $supportNotificationRegistry = new NotificationRegistry();
        NotificationSupportTicketNotifier::registerDefinitions($supportNotificationRegistry);
        $supportNotifier = new NotificationSupportTicketNotifier(new NotificationDispatcher(
            $supportNotificationRegistry,
            new DatabaseNotificationRepository($database),
        ));
        $supportContexts = new SupportContextRegistry([
            new ThreadSupportContextResolver($threads, $authorizer),
            new AccountSupportContextResolver($users, $authorizer),
            new MarketplaceSupportContextResolver(),
            new MarketplaceOrderSupportContextResolver($marketplacePurchaseRepository, $authorizer),
        ]);

        $attachmentCsrf = $this->csrfMiddleware($config, 'attachment');
        $supportCsrf = $this->csrfMiddleware($config, 'support-ticket');
        $bugCsrf = $this->csrfMiddleware($config, 'bug-report');
        $faqCsrf = $this->csrfMiddleware($config, 'faq');
        $portfolioCsrf = $this->csrfMiddleware($config, 'portfolio');
        $groupCsrf = $this->csrfMiddleware($config, 'groups');
        $referralCsrf = $this->csrfMiddleware($config, 'referral');
        $giveawayCsrf = $this->csrfMiddleware($config, 'giveaway');
        $easterEggCsrf = $this->csrfMiddleware($config, 'easteregg');
        $trophyCsrf = $this->csrfMiddleware($config, 'trophy');
        $rewardCsrf = $this->csrfMiddleware($config, 'reward');
        $promotionCsrf = $this->csrfMiddleware($config, 'promotion');
        $marketplaceCategoryCsrf = $this->csrfMiddleware($config, 'marketplace-category');
        $marketplaceCsrf = $this->csrfMiddleware($config, 'marketplace');
        $paymentCsrf = $this->csrfMiddleware($config, 'payment');
        $subscriptionCsrf = $this->csrfMiddleware($config, 'subscription');
        $storeCsrf = $this->csrfMiddleware($config, 'forum-store');
        $advertisingCsrf = $this->csrfMiddleware($config, 'advertising');
        $adminNavigationCsrf = $this->csrfMiddleware($config, 'admin-navigation');
        $publicNavigationCsrf = $this->csrfMiddleware($config, 'public-navigation');
        $adminCommunityCsrf = $this->csrfMiddleware($config, 'admin-community');
        $moduleManagerCsrf = $this->csrfMiddleware($config, 'module-manager');
        $systemIntegrationCsrf = $this->csrfMiddleware($config, 'system-integration');
        $systemOperationsCsrf = $this->csrfMiddleware($config, 'system-operations');
        $analyticsReportCsrf = $this->csrfMiddleware($config, 'analytics-report');
        $layoutBuilderCsrf = $this->csrfMiddleware($config, 'layout-builder');
        $themeCsrf = $this->csrfMiddleware($config, 'theme-management');
        $interactionCsrf = $this->csrfMiddleware($config, 'interaction');
        $conversationCsrf = $this->csrfMiddleware($config, 'conversation');
        $profileActivityCsrf = $this->csrfMiddleware($config, 'profile-activity');
        $profileSettingsCsrf = $this->csrfMiddleware($config, 'profile-settings');
        $accountPreferencesCsrf = $this->csrfMiddleware($config, 'account-preferences');
        $notificationInboxCsrf = $this->csrfMiddleware($config, 'notification-inbox');
        $notificationSoundCsrf = $this->csrfMiddleware($config, 'notification-sound');
        $spellcheckDictionaryCsrf = $this->csrfMiddleware($config, 'spellcheck-dictionary');
        $contentManagerCsrf = $this->csrfMiddleware($config, 'content-manager');
        $authCsrf = $this->csrfMiddleware($config, 'auth-entry');
        $accountSessionCsrf = $this->csrfMiddleware($config, 'account-session');
        $forumCsrf = $this->csrfMiddleware($config, 'forum-write');
        $freshnessCsrf = $this->csrfMiddleware($config, 'thread-freshness');
        $minecraftServerCsrf = $this->csrfMiddleware($config, 'minecraft-server');

        $routes = new RouteCollection();
        $routes->add(new Route(
            'account.data-export',
            [HttpMethod::Get],
            new PathTemplate('/account/data-export'),
            new AccountDataExportHandler($viewerResolver, $database, $basePath),
            [new RateLimitMiddleware(
                $runtime->rateLimitStore(),
                new RateLimitPolicy('account.data-export', 5, 300),
                static function (Request $request) use ($viewerResolver): string {
                    $actor = $viewerResolver->resolve($request);
                    if ($actor !== null) {
                        return 'user:' . $actor->value();
                    }
                    $remote = $request->server()['REMOTE_ADDR'] ?? null;
                    return 'ip:' . (is_string($remote) && $remote !== '' ? $remote : 'unknown');
                },
            )],
        ));
        $routes->add(new Route(
            'system.health',
            [HttpMethod::Get],
            new PathTemplate('/health'),
            new HealthHandler($systemHealth, $config->requireBool('health.public_details')),
        ));
        $routes->add(new Route(
            'pwa.manifest',
            [HttpMethod::Get],
            new PathTemplate('/manifest.webmanifest'),
            new PwaManifestHandler($basePath),
        ));
        $routes->add(new Route(
            'pwa.service-worker',
            [HttpMethod::Get],
            new PathTemplate('/sw.js'),
            new PwaServiceWorkerHandler($this->projectRoot . '/public/sw.js', $basePath),
        ));
        ApiV1RouteRegistrar::register(
            $routes,
            new DatabasePublicApiV1ReadRepository($database),
            new DatabasePrivateApiV1ReadRepository($database),
            new ApiV1CredentialResolver(new DatabaseApiV1CredentialRepository($database)),
            new PermissionEngineApiV1AccountPermissionChecker($authorizer),
            $runtime->rateLimitStore(),
            new CoreAuditRecorder($database, new DatabaseAuditEventStore($database)),
            $socialInteractions,
        );
        $routes->add(new Route(
            'auth.login',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/login'),
            $loginHandler,
            [$authCsrf],
        ));
        $routes->add(new Route(
            'auth.mfa.duo.callback',
            [HttpMethod::Get],
            new PathTemplate('/mfa/duo/callback'),
            new DuoMfaCallbackHandler($loginHandler),
        ));
        $routes->add(new Route(
            'auth.logout',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/logout'),
            $logoutHandler,
            [$authCsrf],
        ));
        $routes->add(new Route(
            'auth.register',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/register'),
            $registerHandler,
            [$authCsrf],
        ));
        $routes->add(new Route(
            'auth.verify-email',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/verify-email'),
            $emailVerificationHandler,
            [$authCsrf],
        ));
        $routes->add(new Route(
            'auth.forgot-password',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/forgot-password'),
            $passwordResetRequestHandler,
            [$authCsrf],
        ));
        $routes->add(new Route(
            'auth.reset-password',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/reset-password'),
            $passwordResetHandler,
            [$authCsrf],
        ));
        $routes->add(new Route(
            'auth.mfa.enroll',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/mfa/enroll'),
            $mfaEnrollmentHandler,
            [$authCsrf],
        ));
        $routes->add(new Route(
            'auth.oauth.start',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/oauth/{provider}/start', ['provider'=>'google|discord|github|microsoft|twitch']),
            $oauthStartHandler,
            [$authCsrf],
        ));
        $routes->add(new Route(
            'auth.oauth.callback',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/oauth/{provider}/callback', ['provider'=>'google|discord|github|microsoft|twitch']),
            $oauthCallbackHandler,
            [$authCsrf],
        ));
        $routes->add(new Route(
            'account.security',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/account/security'),
            $accountSecurityHandler,
            [$authCsrf],
        ));
        $routes->add(new Route(
            'account.index',
            [HttpMethod::Get],
            new PathTemplate('/account'),
            new AccountDashboardHandler(
                $viewerResolver,
                $users,
                $profileService,
                $basePath,
                $activityFeed,
                $directConversationRepository,
                $notificationInbox,
                $notificationSound,
                $mfaFactorAvailability,
                $authorizer,
                new ProfileDirectoryReader($database),
            ),
        ));
        $routes->add(new Route(
            'account.preferences',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/account/preferences'),
            new AccountPreferencesHandler(
                $viewerResolver,
                $profileService,
                $presence,
                $notificationSound,
                $basePath,
            ),
            [$accountPreferencesCsrf],
        ));
        $routes->add(new Route(
            'account.sessions',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/account/sessions'),
            new AccountSessionsHandler(
                $authSessionIndex,
                $viewerResolver,
                $basePath,
                $config->requireString('authentication.session.cookie_name'),
                new DateTimeZone($config->requireString('site.timezone')),
            ),
            [$accountSessionCsrf],
        ));
        $directConversationHandler = new DirectConversationHandler(
            $directConversationRepository,
            $users,
            $socialRepository,
            $viewerResolver,
            $authorizer,
            $basePath,
            new DateTimeZone($config->requireString('site.timezone')),
        );
        $routes->add(new Route(
            'account.conversations',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/account/conversations'),
            $directConversationHandler,
            [$conversationCsrf],
        ));
        $routes->add(new Route(
            'account.conversation.detail',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/account/conversations/{conversationId}', ['conversationId'=>'[0-9a-f]{32}']),
            $directConversationHandler,
            [$conversationCsrf],
        ));
        $routes->add(new Route('home', [HttpMethod::Get], new PathTemplate('/'), $forumIndexHandler));
        foreach ([
            ['help.contact','/help/contact'],
            ['help.terms','/help/terms'],
            ['help.privacy','/help/privacy'],
            ['help.cookies','/help/cookies'],
            ['help.bb-codes','/help/bb-codes'],
            ['help.smilies','/help/smilies'],
            ['help.trophies','/help/trophies'],
            ['help.rss','/help/rss'],
        ] as [$routeName,$routePath]) {
            $routes->add(new Route(
                $routeName,
                [HttpMethod::Get],
                new PathTemplate($routePath),
                $publicReferenceHandler,
            ));
        }
        $routes->add(new Route('forum.index', [HttpMethod::Get], new PathTemplate('/forums'), $forumIndexHandler));
        $routes->add(new Route(
            'forum.tag',
            [HttpMethod::Get],
            new PathTemplate('/tags/{tag}'),
            $tagDiscoveryHandler,
        ));
        $routes->add(new Route(
            'thread.create',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/forums/{slug}/new-thread', ['slug'=>'[a-z0-9]+(?:-[a-z0-9]+)*']),
            $threadCreateHandler,
            [$forumCsrf],
        ));
        $routes->add(new Route(
            'forum.view',
            [HttpMethod::Get],
            new PathTemplate('/forums/{slug}', ['slug'=>'[a-z0-9]+(?:-[a-z0-9]+)*']),
            $forumViewHandler,
            [$forumCsrf],
        ));
        $routes->add(new Route(
            'forum.watch',
            [HttpMethod::Post],
            new PathTemplate('/forums/{slug}/watch', ['slug'=>'[a-z0-9]+(?:-[a-z0-9]+)*']),
            new DiscussionWatchHandler(
                $nodes,
                $threads,
                $discussionState,
                $viewerResolver,
                $authorizer,
                $basePath,
                false,
            ),
            [$forumCsrf],
        ));
        $routes->add(new Route(
            'forum.mark-read',
            [HttpMethod::Post],
            new PathTemplate('/forums/{slug}/mark-read', ['slug'=>'[a-z0-9]+(?:-[a-z0-9]+)*']),
            new ForumMarkReadHandler(
                $nodes,
                $threads,
                $discussionState,
                $viewerResolver,
                $authorizer,
                $basePath,
            ),
            [$forumCsrf],
        ));
        $routes->add(new Route(
            'thread.viewers',
            [HttpMethod::Get],
            new PathTemplate('/threads/{threadId}/viewers', ['threadId'=>'[a-f0-9]{32}']),
            $threadViewHandler,
            [$forumCsrf],
        ));
        $routes->add(new Route(
            'thread.view',
            [HttpMethod::Get],
            new PathTemplate('/threads/{threadId}', ['threadId'=>'[a-f0-9]{32}']),
            $threadViewHandler,
            [$forumCsrf],
        ));
        $routes->add(new Route(
            'thread.solution',
            [HttpMethod::Post],
            new PathTemplate('/threads/{threadId}/solution', ['threadId'=>'[a-f0-9]{32}']),
            new ThreadSolutionHandler(
                $threads,
                $nodes,
                $threadSolutions,
                $viewerResolver,
                $authorizer,
                $basePath,
            ),
            [$forumCsrf],
        ));
        $routes->add(new Route(
            'thread.watch',
            [HttpMethod::Post],
            new PathTemplate('/threads/{threadId}/watch', ['threadId'=>'[a-f0-9]{32}']),
            new DiscussionWatchHandler(
                $nodes,
                $threads,
                $discussionState,
                $viewerResolver,
                $authorizer,
                $basePath,
                true,
            ),
            [$forumCsrf],
        ));
        $routes->add(new Route(
            'thread.reply',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/threads/{threadId}/reply', ['threadId'=>'[a-f0-9]{32}']),
            $threadReplyHandler,
            [$forumCsrf],
        ));
        $routes->add(new Route(
            'post.edit',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/posts/{postId}/edit', ['postId'=>'[a-f0-9]{32}']),
            $postEditHandler,
            [$forumCsrf],
        ));
        $routes->add(new Route(
            'bug.report.create',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/bugs/report'),
            new BugReportFormHandler(
                $database,
                $bugReports,
                $bugDiagnostics,
                $bugIntake,
                $bugDiagnosticCollector,
                $storage,
                $attachmentInspector,
                $attachmentQuota,
                $viewerResolver,
                $authorizer,
                new VerifiedUploadedAttachmentReader(),
                $basePath,
            ),
            [$bugCsrf],
        ));
        $routes->add(new Route(
            'bug.reports.mine',
            [HttpMethod::Get],
            new PathTemplate('/bugs'),
            new MyBugReportsHandler(
                $database,
                $bugReports,
                $viewerResolver,
                $authorizer,
                $basePath,
            ),
        ));
        $routes->add(new Route(
            'bug.staff.dashboard',
            [HttpMethod::Get],
            new PathTemplate('/bugs/staff'),
            new BugStaffDashboardHandler(
                $database,
                $bugReports,
                $bugStaff,
                $viewerResolver,
                $authorizer,
                $users,
                $bugNotifier,
                $bugAudit,
                $basePath,
            ),
        ));
        $routes->add(new Route(
            'bug.staff.export',
            [HttpMethod::Get],
            new PathTemplate('/bugs/staff/export.csv'),
            new BugStaffExportHandler(
                $database,
                $bugReports,
                $bugStaff,
                $viewerResolver,
                $authorizer,
                $users,
                $bugNotifier,
                $bugAudit,
            ),
        ));
        $routes->add(new Route(
            'bug.report.detail',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/bugs/{reportId}', ['reportId'=>'[0-9a-f]{32}']),
            new BugReportDetailHandler(
                $database,
                $bugReports,
                $bugIntake,
                $bugConversation,
                $bugStaff,
                $viewerResolver,
                $authorizer,
                $users,
                $bugNotifier,
                $bugAudit,
                $basePath,
            ),
            [$bugCsrf],
        ));
        $routes->add(new Route(
            'bug.report.attachment',
            [HttpMethod::Get],
            new PathTemplate(
                '/bugs/{reportId}/attachments/{attachmentId}',
                ['reportId'=>'[0-9a-f]{32}','attachmentId'=>'[0-9a-f]{32}'],
            ),
            new BugAttachmentDownloadHandler(
                $database,
                $bugReports,
                $bugIntake,
                $storage,
                $viewerResolver,
                $authorizer,
                new AttachmentDownloadResponseFactory(),
            ),
        ));
        $routes->add(new Route(
            'server.index',
            [HttpMethod::Get],
            new PathTemplate('/servers'),
            new MinecraftServerDirectoryHandler($minecraftServers, $viewerResolver, $basePath, $authorizer),
        ));
        $routes->add(new Route(
            'server.compare',
            [HttpMethod::Get],
            new PathTemplate('/servers/compare'),
            new MinecraftServerCompareHandler($minecraftServers, $viewerResolver, $basePath, $authorizer),
        ));
        $routes->add(new Route(
            'server.seasons',
            [HttpMethod::Get],
            new PathTemplate('/servers/seasons'),
            new MinecraftServerSeasonsHandler($minecraftServers, $viewerResolver, $basePath, $authorizer),
        ));
        $routes->add(new Route(
            'server.manage.index',
            [HttpMethod::Get,HttpMethod::Post],
            new PathTemplate('/servers/manage'),
            new MinecraftServerManageHandler($minecraftServers, $users, $viewerResolver, $basePath, $authorizer),
            [$minecraftServerCsrf],
        ));
        $routes->add(new Route(
            'server.edit',
            [HttpMethod::Get,HttpMethod::Post],
            new PathTemplate('/servers/{serverId}/edit', ['serverId'=>'[0-9a-f]{32}']),
            new MinecraftServerManageHandler($minecraftServers, $users, $viewerResolver, $basePath, $authorizer),
            [$minecraftServerCsrf],
        ));
        $routes->add(new Route(
            'server.transfer',
            [HttpMethod::Get,HttpMethod::Post],
            new PathTemplate('/servers/{serverId}/transfer', ['serverId'=>'[0-9a-f]{32}']),
            new MinecraftServerManageHandler($minecraftServers, $users, $viewerResolver, $basePath, $authorizer),
            [$minecraftServerCsrf],
        ));
        $routes->add(new Route(
            'server.manage',
            [HttpMethod::Get,HttpMethod::Post],
            new PathTemplate('/servers/{serverId}/manage', ['serverId'=>'[0-9a-f]{32}']),
            new MinecraftServerManageHandler($minecraftServers, $users, $viewerResolver, $basePath, $authorizer),
            [$minecraftServerCsrf],
        ));
        $routes->add(new Route(
            'server.verify',
            [HttpMethod::Get,HttpMethod::Post],
            new PathTemplate('/servers/{serverId}/verify', ['serverId'=>'[0-9a-f]{32}']),
            new MinecraftServerClaimHandler($minecraftServers, $viewerResolver, $basePath, $authorizer),
            [$minecraftServerCsrf],
        ));
        $routes->add(new Route(
            'server.claim',
            [HttpMethod::Get,HttpMethod::Post],
            new PathTemplate('/servers/{serverId}/claim', ['serverId'=>'[0-9a-f]{32}']),
            new MinecraftServerClaimHandler($minecraftServers, $viewerResolver, $basePath, $authorizer),
            [$minecraftServerCsrf],
        ));
        $routes->add(new Route(
            'server.updates',
            [HttpMethod::Get],
            new PathTemplate('/servers/{serverId}/updates', ['serverId'=>'[0-9a-f]{32}']),
            new MinecraftServerUpdatesHandler($minecraftServers, $viewerResolver, $basePath, $authorizer),
        ));
        $routes->add(new Route(
            'server.stats',
            [HttpMethod::Get],
            new PathTemplate('/servers/{serverId}/stats', ['serverId'=>'[0-9a-f]{32}']),
            new MinecraftServerStatisticsHandler($minecraftServers, $viewerResolver, $basePath, $authorizer),
        ));
        $routes->add(new Route(
            'server.statistics',
            [HttpMethod::Get],
            new PathTemplate('/servers/{serverId}/statistics', ['serverId'=>'[0-9a-f]{32}']),
            new MinecraftServerStatisticsHandler($minecraftServers, $viewerResolver, $basePath, $authorizer),
        ));
        $routes->add(new Route(
            'server.team',
            [HttpMethod::Get,HttpMethod::Post],
            new PathTemplate('/servers/{serverId}/team', ['serverId'=>'[0-9a-f]{32}']),
            new MinecraftServerTeamHandler($minecraftServers, $users, $viewerResolver, $basePath, $authorizer),
            [$minecraftServerCsrf],
        ));
        $routes->add(new Route(
            'server.vote-settings',
            [HttpMethod::Get,HttpMethod::Post],
            new PathTemplate('/servers/{serverId}/vote-settings', ['serverId'=>'[0-9a-f]{32}']),
            new MinecraftServerVoteSettingsHandler($minecraftServers, $viewerResolver, $basePath, $authorizer),
            [$minecraftServerCsrf],
        ));
        $routes->add(new Route(
            'server.vote-feed',
            [HttpMethod::Get],
            new PathTemplate('/servers/{serverId}/vote-feed', ['serverId'=>'[0-9a-f]{32}']),
            new MinecraftServerVoteFeedHandler($minecraftServers),
        ));
        $routes->add(new Route(
            'server.vote',
            [HttpMethod::Post],
            new PathTemplate('/servers/{serverId}/vote', ['serverId'=>'[0-9a-f]{32}']),
            new MinecraftServerVoteHandler($minecraftServers, $viewerResolver, $basePath),
            [$minecraftServerCsrf],
        ));
        $routes->add(new Route(
            'server.detail',
            [HttpMethod::Get],
            new PathTemplate('/servers/{serverId}', ['serverId'=>'[0-9a-f]{32}']),
            new MinecraftServerDetailHandler($minecraftServers, $viewerResolver, $basePath, $authorizer),
            [$minecraftServerCsrf],
        ));
        $routes->add(new Route(
            'faq.index',
            [HttpMethod::Get],
            new PathTemplate('/faq'),
            new FaqIndexHandler($faq, $viewerResolver, $basePath, '/faq', $authorizer),
        ));
        $routes->add(new Route(
            'help.index',
            [HttpMethod::Get],
            new PathTemplate('/help'),
            new FaqIndexHandler($faq, $viewerResolver, $basePath, '/help', $authorizer),
        ));
        $routes->add(new Route(
            'marketplace.index',
            [HttpMethod::Get],
            new PathTemplate('/marketplace'),
            new MarketplaceBrowseHandler($marketplace,$viewerResolver,$basePath,$authorizer),
        ));
        $routes->add(new Route(
            'marketplace.detail',
            [HttpMethod::Get],
            new PathTemplate('/marketplace/listings/{listingId}',['listingId'=>'[0-9a-f]{32}']),
            new MarketplaceDetailHandler($marketplace,$marketplaceExternalSales,$marketplacePurchases,$users,$viewerResolver,$basePath,$authorizer,$profileService,$accessPolicy),
            [$marketplaceCsrf],
        ));
        $routes->add(new Route(
            'marketplace.media.download',
            [HttpMethod::Get],
            new PathTemplate('/marketplace/media/{mediaId}',['mediaId'=>'[0-9a-f]{32}']),
            new MarketplaceMediaDownloadHandler($marketplaceMedia,$viewerResolver),
        ));
        $routes->add(new Route(
            'marketplace.media.upload',
            [HttpMethod::Post],
            new PathTemplate('/marketplace/listings/{listingId}/media',['listingId'=>'[0-9a-f]{32}']),
            new MarketplaceMediaUploadHandler(
                $marketplaceMedia,$viewerResolver,new VerifiedUploadedAttachmentReader(),$attachmentQuota,$basePath
            ),
            [$marketplaceCsrf],
        ));
        $routes->add(new Route(
            'marketplace.review',
            [HttpMethod::Post],
            new PathTemplate('/marketplace/listings/{listingId}/review',['listingId'=>'[0-9a-f]{32}']),
            new MarketplaceReviewHandler($marketplace,$viewerResolver,$basePath),
            [$marketplaceCsrf],
        ));
        $routes->add(new Route(
            'marketplace.seller',
            [HttpMethod::Get],
            new PathTemplate('/marketplace/sellers/{username}'),
            new MarketplaceSellerHandler($marketplace,$users,$viewerResolver,$basePath,$authorizer,$profileService,$accessPolicy),
        ));
        $routes->add(new Route(
            'marketplace.manage',
            [HttpMethod::Get,HttpMethod::Post],
            new PathTemplate('/marketplace/manage'),
            new MarketplaceManageHandler($marketplace,$marketplacePurchases,$users,$viewerResolver,$basePath,$authorizer),
            [$marketplaceCsrf],
        ));
        $routes->add(new Route(
            'marketplace.cart',
            [HttpMethod::Get],
            new PathTemplate('/marketplace/cart'),
            new MarketplaceCartHandler($marketplacePurchases,$viewerResolver,$basePath),
            [$marketplaceCsrf],
        ));
        $routes->add(new Route(
            'marketplace.cart.item',
            [HttpMethod::Post],
            new PathTemplate('/marketplace/cart/{listingId}',['listingId'=>'[0-9a-f]{32}']),
            new MarketplaceCartItemHandler($marketplacePurchases,$viewerResolver,$basePath),
            [$marketplaceCsrf],
        ));
        $routes->add(new Route(
            'marketplace.checkout',
            [HttpMethod::Get,HttpMethod::Post],
            new PathTemplate('/marketplace/checkout'),
            new MarketplaceCheckoutHandler($marketplacePurchases,$viewerResolver,$basePath),
            [$marketplaceCsrf],
        ));
        $routes->add(new Route(
            'marketplace.orders',
            [HttpMethod::Get],
            new PathTemplate('/marketplace/orders'),
            new MarketplaceOrdersHandler($marketplacePurchases,$marketplaceSellerLedger,$viewerResolver,$basePath),
            [$marketplaceCsrf],
        ));
        $routes->add(new Route(
            'marketplace.wallet',
            [HttpMethod::Get,HttpMethod::Post],
            new PathTemplate('/marketplace/wallet'),
            new MarketplaceWalletHandler($walletLedger,$walletTopUps,$viewerResolver,$basePath),
            [$marketplaceCsrf],
        ));
        $routes->add(new Route(
            'marketplace.wallet.summary',
            [HttpMethod::Get],
            new PathTemplate('/marketplace/wallet/summary'),
            new MarketplaceWalletSummaryHandler($walletLedger,$viewerResolver),
        ));
        $routes->add(new Route(
            'marketplace.payouts',
            [HttpMethod::Get,HttpMethod::Post],
            new PathTemplate('/marketplace/payouts'),
            new MarketplaceSellerPayoutHandler($marketplaceSellerPayouts,$viewerResolver,$basePath),
            [$marketplaceCsrf],
        ));
        $routes->add(new Route(
            'marketplace.order.detail',
            [HttpMethod::Get,HttpMethod::Post],
            new PathTemplate('/marketplace/orders/{orderId}',['orderId'=>'[0-9a-f]{32}']),
            new MarketplaceOrderDetailHandler($marketplacePurchases,$marketplaceDelivery,$payments,$users,$viewerResolver,$basePath),
            [$marketplaceCsrf],
        ));
        $routes->add(new Route(
            'marketplace.order.payment',
            [HttpMethod::Post],
            new PathTemplate('/marketplace/orders/{orderId}/payment',['orderId'=>'[0-9a-f]{32}']),
            new MarketplaceOrderPaymentHandler($payments,$viewerResolver,$basePath),
            [$marketplaceCsrf],
        ));
        $routes->add(new Route(
            'store.index',
            [HttpMethod::Get,HttpMethod::Post],
            new PathTemplate('/store'),
            new ForumStoreHandler($forumStore,$database,$viewerResolver,$basePath),
            [$storeCsrf],
        ));
        $routes->add(new Route(
            'store.manage',
            [HttpMethod::Get,HttpMethod::Post],
            new PathTemplate('/admin/store'),
            new ForumStoreHandler($forumStore,$database,$viewerResolver,$basePath,true),
            [$storeCsrf],
        ));
        $routes->add(new Route(
            'store.payment.webhook',
            [HttpMethod::Post],
            new PathTemplate('/store/payments/webhooks/{providerKey}',['providerKey'=>'[a-z][a-z0-9._-]{1,63}']),
            new ForumStoreWebhookHandler($forumStore),
        ));
        $routes->add(new Route(
            'account.upgrades',
            [HttpMethod::Get],
            new PathTemplate('/account/upgrades'),
            new SubscriptionAccountHandler($subscriptionService,$viewerResolver,$basePath),
            [$subscriptionCsrf],
        ));
        $routes->add(new Route(
            'account.upgrades.purchase',
            [HttpMethod::Post],
            new PathTemplate('/account/upgrades/{planId}/purchase',['planId'=>'[0-9a-f]{32}']),
            new SubscriptionPurchaseHandler($subscriptionService,$viewerResolver,$basePath),
            [$subscriptionCsrf],
        ));
        $routes->add(new Route(
            'subscription.webhook',
            [HttpMethod::Post],
            new PathTemplate('/subscriptions/payments/webhooks/{providerKey}',['providerKey'=>'[a-z][a-z0-9._-]{1,63}']),
            new SubscriptionWebhookHandler($subscriptionService,$forumStore),
        ));
        $routes->add(new Route(
            'subscription.manage',
            [HttpMethod::Get,HttpMethod::Post],
            new PathTemplate('/admin/subscriptions'),
            new SubscriptionManageHandler(
                $subscriptionService,$subscriptionRepository,$users,$viewerResolver,$basePath
            ),
            [$subscriptionCsrf],
        ));
        $routes->add(new Route(
            'payment.webhook',
            [HttpMethod::Post],
            new PathTemplate('/payments/webhooks/{providerKey}',['providerKey'=>'[a-z][a-z0-9._-]{1,63}']),
            new PaymentWebhookHandler($payments,$basePath,$forumStore),
        ));
        $routes->add(new Route(
            'marketplace.internal.manage',
            [HttpMethod::Get,HttpMethod::Post],
            new PathTemplate('/marketplace/manage/internal/{listingId}',['listingId'=>'[0-9a-f]{32}']),
            new MarketplaceInternalSaleManageHandler($marketplacePurchases,$marketplace,$viewerResolver,$basePath),
            [$marketplaceCsrf],
        ));
        $routes->add(new Route(
            'marketplace.delivery.manage',
            [HttpMethod::Get,HttpMethod::Post],
            new PathTemplate('/marketplace/manage/delivery/{listingId}',['listingId'=>'[0-9a-f]{32}']),
            new MarketplaceDeliveryManageHandler(
                $marketplaceDelivery,$marketplace,$viewerResolver,new VerifiedUploadedAttachmentReader(),
                $attachmentQuota,$basePath
            ),
            [$marketplaceCsrf],
        ));
        $routes->add(new Route(
            'marketplace.order.delivery',
            [HttpMethod::Get,HttpMethod::Post],
            new PathTemplate(
                '/marketplace/orders/{orderId}/delivery/{itemId}/{action}',
                [
                    'orderId'=>'[0-9a-f]{32}',
                    'itemId'=>'[0-9a-f]{32}',
                    'action'=>'(?:fulfill|reveal|download)',
                ],
            ),
            new MarketplaceOrderDeliveryHandler($marketplaceDelivery,$viewerResolver,$basePath),
            [$marketplaceCsrf],
        ));
        $routes->add(new Route(
            'marketplace.external.warning',
            [HttpMethod::Get],
            new PathTemplate('/marketplace/listings/{listingId}/external',['listingId'=>'[0-9a-f]{32}']),
            new MarketplaceExternalSaleWarningHandler($marketplaceExternalSales,$marketplace,$viewerResolver,$basePath),
            [$marketplaceCsrf],
        ));
        $routes->add(new Route(
            'marketplace.external.go',
            [HttpMethod::Post],
            new PathTemplate('/marketplace/listings/{listingId}/external/go',['listingId'=>'[0-9a-f]{32}']),
            new MarketplaceExternalSaleRedirectHandler($marketplaceExternalSales,$viewerResolver),
            [$marketplaceCsrf],
        ));
        $routes->add(new Route(
            'marketplace.external.manage',
            [HttpMethod::Get,HttpMethod::Post],
            new PathTemplate('/marketplace/manage/external/{listingId}',['listingId'=>'[0-9a-f]{32}']),
            new MarketplaceExternalSaleManageHandler($marketplaceExternalSales,$viewerResolver,$basePath),
            [$marketplaceCsrf],
        ));
        $routes->add(new Route(
            'marketplace.category.manage',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/admin/marketplace/categories'),
            new MarketplaceCategoryManageHandler($marketplace, $viewerResolver, $basePath, $this->projectRoot),
            [$marketplaceCategoryCsrf],
        ));
        $routes->add(new Route(
            'payment.manage',
            [HttpMethod::Get,HttpMethod::Post],
            new PathTemplate('/admin/payments'),
            new PaymentManageHandler($payments,new PaymentReconciliationReportService($database),$viewerResolver,$basePath,$authorizer),
            [$paymentCsrf],
        ));
        $routes->add(new Route(
            'payment.marketplace-payouts',
            [HttpMethod::Get,HttpMethod::Post],
            new PathTemplate('/admin/marketplace/payouts'),
            new MarketplaceSellerPayoutManageHandler($marketplaceSellerPayouts,$viewerResolver,$authorizer,$basePath),
            [$paymentCsrf],
        ));
        $routes->add(new Route(
            'reward.manage',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/admin/rewards'),
            new RewardManageHandler($rewards, $viewerResolver, $basePath),
            [$rewardCsrf],
        ));
        $routes->add(new Route(
            'promotion.manage',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/admin/promotions'),
            new PromotionManageHandler($promotions, $users, $viewerResolver, $basePath),
            [$promotionCsrf],
        ));
        $routes->add(new Route(
            'trophy.manage',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/admin/trophies'),
            new TrophyManageHandler($trophies, $users, $viewerResolver, $basePath, $this->projectRoot),
            [$trophyCsrf],
        ));
        $routes->add(new Route(
            'easteregg.manage',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/admin/easter-eggs'),
            new EasterEggManageHandler($easterEggs, $viewerResolver, $basePath),
            [$easterEggCsrf],
        ));
        $routes->add(new Route(
            'faq.manage',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/faq/manage'),
            new FaqManageHandler($faq, $viewerResolver, $basePath, $authorizer),
            [$faqCsrf],
        ));
        $routes->add(new Route(
            'faq.manage.support-drafts',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/faq/manage/support-drafts'),
            new FaqSupportDraftHandler($faq, $faqSupportBridge, $viewerResolver, $basePath, $authorizer),
            [$faqCsrf],
        ));
        $routes->add(new Route(
            'faq.article.id',
            [HttpMethod::Get],
            new PathTemplate('/faq/articles/{articleId}', ['articleId'=>'[0-9a-f]{32}']),
            new FaqArticleIdHandler($faq, $viewerResolver, $basePath),
        ));
        $routes->add(new Route(
            'faq.article',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate(
                '/faq/{language}/{slug}',
                [
                    'language'=>'[A-Za-z]{2,8}(?:-[A-Za-z0-9]{1,8})*',
                    'slug'=>'[a-z0-9][a-z0-9-]{1,159}',
                ],
            ),
            new FaqArticleHandler($faq, $viewerResolver, $basePath, $authorizer),
            [$faqCsrf],
        ));
        $routes->add(new Route(
            'support.ticket.new',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/support/new'),
            new SupportTicketFormHandler(
                $database,
                $supportTickets,
                $supportIntake,
                $supportConversation,
                $faqSupportBridge,
                new DatabaseSupportSubmissionRateLimiter($database),
                $supportContexts,
                $storage,
                $attachmentInspector,
                $attachmentQuota,
                $viewerResolver,
                $authorizer,
                new VerifiedUploadedAttachmentReader(),
                $basePath,
                $supportAudit,
            ),
            [$supportCsrf],
        ));
        $routes->add(new Route(
            'support.tickets.mine',
            [HttpMethod::Get],
            new PathTemplate('/support/tickets'),
            new MyTicketsHandler(
                $supportTickets,
                $supportReporting,
                $viewerResolver,
                $authorizer,
                $basePath,
            ),
        ));
        $routes->add(new Route(
            'support.staff.dashboard',
            [HttpMethod::Get],
            new PathTemplate('/support/staff'),
            new SupportStaffDashboardHandler(
                $supportTickets,
                $supportReporting,
                $viewerResolver,
                $authorizer,
                $basePath,
            ),
        ));
        $routes->add(new Route(
            'admin.support.dashboard',
            [HttpMethod::Get],
            new PathTemplate('/admin/support'),
            new SupportStaffDashboardHandler(
                $supportTickets,
                $supportReporting,
                $viewerResolver,
                $authorizer,
                $basePath,
                true,
            ),
        ));
        $routes->add(new Route(
            'support.ticket.detail',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/support/tickets/{ticketId}', ['ticketId'=>'[0-9a-f]{32}']),
            new SupportTicketDetailHandler(
                $database,
                $supportTickets,
                $supportIntake,
                $supportConversation,
                $faqSupportBridge,
                $viewerResolver,
                $authorizer,
                $users,
                $supportNotifier,
                $basePath,
                $supportAudit,
            ),
            [$supportCsrf],
        ));
        $routes->add(new Route(
            'admin.support.ticket.detail',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/admin/support/tickets/{ticketId}', ['ticketId'=>'[0-9a-f]{32}']),
            new SupportTicketDetailHandler(
                $database,
                $supportTickets,
                $supportIntake,
                $supportConversation,
                $faqSupportBridge,
                $viewerResolver,
                $authorizer,
                $users,
                $supportNotifier,
                $basePath,
                $supportAudit,
                true,
            ),
            [$supportCsrf],
        ));
        $routes->add(new Route(
            'support.ticket.attachment',
            [HttpMethod::Get],
            new PathTemplate(
                '/support/tickets/{ticketId}/attachments/{attachmentId}',
                ['ticketId'=>'[0-9a-f]{32}','attachmentId'=>'[0-9a-f]{32}'],
            ),
            new SupportAttachmentDownloadHandler(
                $database,
                $supportTickets,
                $supportIntake,
                $storage,
                $viewerResolver,
                $authorizer,
                new AttachmentDownloadResponseFactory(),
            ),
        ));
        $routes->add(new Route(
            'admin.support.ticket.attachment',
            [HttpMethod::Get],
            new PathTemplate(
                '/admin/support/tickets/{ticketId}/attachments/{attachmentId}',
                ['ticketId'=>'[0-9a-f]{32}','attachmentId'=>'[0-9a-f]{32}'],
            ),
            new SupportAttachmentDownloadHandler(
                $database,
                $supportTickets,
                $supportIntake,
                $storage,
                $viewerResolver,
                $authorizer,
                new AttachmentDownloadResponseFactory(),
                true,
            ),
        ));
        $routes->add(new Route(
            'giveaway.index',
            [HttpMethod::Get],
            new PathTemplate('/giveaways'),
            new GiveawayIndexHandler($giveaways, $viewerResolver, $basePath),
        ));
        $routes->add(new Route(
            'giveaway.manage',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/giveaways/manage'),
            new GiveawayManageHandler($giveaways, $giveawayParticipation, $giveawayDraws, $viewerResolver, $basePath),
            [$giveawayCsrf],
        ));
        $routes->add(new Route(
            'giveaway.detail',
            [HttpMethod::Get],
            new PathTemplate('/giveaways/{giveawayId}', ['giveawayId'=>'[0-9a-f]{32}']),
            new GiveawayDetailHandler(
                $giveaways,
                $giveawayParticipation,
                $giveawayFingerprint,
                $viewerResolver,
                $basePath,
            ),
            [$giveawayCsrf],
        ));
        $routes->add(new Route(
            'giveaway.proof',
            [HttpMethod::Get],
            new PathTemplate('/giveaways/{giveawayId}/proof', ['giveawayId'=>'[0-9a-f]{32}']),
            new GiveawayProofHandler($giveaways, $giveawayDraws, $users, $viewerResolver, $basePath),
        ));
        $routes->add(new Route(
            'giveaway.enter',
            [HttpMethod::Post],
            new PathTemplate('/giveaways/{giveawayId}/enter', ['giveawayId'=>'[0-9a-f]{32}']),
            new GiveawayEnterHandler(
                $giveaways,
                $giveawayParticipation,
                $giveawayFingerprint,
                $viewerResolver,
                $basePath,
            ),
            [$giveawayCsrf],
        ));
        $routes->add(new Route(
            'referral.redirect',
            [HttpMethod::Get],
            new PathTemplate('/ref/{code}', ['code'=>'[A-Za-z0-9_-]{24,64}']),
            new ReferralRedirectHandler($referrals, $basePath),
        ));
        $routes->add(new Route(
            'referral.account',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/account/referrals'),
            new ReferralAccountHandler(
                $referrals,
                $viewerResolver,
                $basePath,
                RuntimeCanonicalUrlResolver::resolve($config->requireString('routing.canonical_url')),
            ),
            [$referralCsrf],
        ));
        $routes->add(new Route(
            'account.invites',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/account/invites'),
            new ReferralAccountHandler(
                $referrals,
                $viewerResolver,
                $basePath,
                RuntimeCanonicalUrlResolver::resolve($config->requireString('routing.canonical_url')),
            ),
            [$referralCsrf],
        ));
        $routes->add(new Route(
            'referral.manage',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/referrals/manage'),
            new ReferralManageHandler($referrals, $viewerResolver, $basePath),
            [$referralCsrf],
        ));
        $routes->add(new Route(
            'group.index',
            [HttpMethod::Get],
            new PathTemplate('/groups'),
            new CommunityGroupIndexHandler($groups, $viewerResolver, $basePath, $authorizer),
        ));
        $routes->add(new Route(
            'group.mine',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/groups/mine'),
            new CommunityGroupMineHandler($groups, $viewerResolver, $basePath, $authorizer),
            [$groupCsrf],
        ));
        $routes->add(new Route(
            'group.detail',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/groups/{groupId}', ['groupId'=>'[0-9a-f]{32}']),
            new CommunityGroupDetailHandler($groups, $groupEvents, $groupDiscussions, $users, $viewerResolver, $basePath, $groupCovers, $authorizer),
            [$groupCsrf],
        ));
        $routes->add(new Route(
            'group.cover',
            [HttpMethod::Get],
            new PathTemplate('/groups/{groupId}/cover', ['groupId'=>'[0-9a-f]{32}']),
            new CommunityGroupCoverHandler($groupCovers, 'cover'),
        ));
        $routes->add(new Route(
            'group.icon',
            [HttpMethod::Get],
            new PathTemplate('/groups/{groupId}/icon', ['groupId'=>'[0-9a-f]{32}']),
            new CommunityGroupCoverHandler($groupCovers, 'icon'),
        ));
        $routes->add(new Route(
            'portfolio.index',
            [HttpMethod::Get],
            new PathTemplate('/portfolio'),
            new PortfolioIndexHandler($portfolio, $viewerResolver, $basePath),
        ));
        $routes->add(new Route(
            'portfolio.manage',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/portfolio/manage'),
            new PortfolioManageHandler($portfolio, $viewerResolver, $basePath),
            [$portfolioCsrf],
        ));
        $routes->add(new Route(
            'portfolio.media.download',
            [HttpMethod::Get],
            new PathTemplate('/portfolio/media/{mediaId}', ['mediaId'=>'[0-9a-f]{32}']),
            new PortfolioMediaDownloadHandler($portfolioMedia, $viewerResolver),
        ));
        $routes->add(new Route(
            'portfolio.media.upload',
            [HttpMethod::Post],
            new PathTemplate('/portfolio/{projectId}/media', ['projectId'=>'[0-9a-f]{32}']),
            new PortfolioMediaUploadHandler(
                $portfolioMedia,
                $viewerResolver,
                new VerifiedUploadedAttachmentReader(),
                $attachmentQuota,
                $basePath,
            ),
            [$portfolioCsrf],
        ));
        $routes->add(new Route(
            'portfolio.project',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/portfolio/{projectId}', ['projectId'=>'[0-9a-f]{32}']),
            new PortfolioProjectHandler($portfolio, $users, $viewerResolver, $basePath),
            [$portfolioCsrf],
        ));
        $threadDiscoveryHandler = new ThreadDiscoveryHandler(
            $threadDiscovery,
            $viewerResolver,
            $basePath,
            new DateTimeZone($config->requireString('site.timezone')),
            $forumStats,
            $presence,
            $activityFeed,
        );
        $routes->add(new Route(
            'activity.threads',
            [HttpMethod::Get],
            new PathTemplate('/activity/threads'),
            $threadDiscoveryHandler,
        ));
        $routes->add(new Route(
            'activity.threads.mode',
            [HttpMethod::Get],
            new PathTemplate('/activity/threads/{mode}', ['mode'=>'new|unread|trending|featured|no-replies|mine|participated|recent']),
            $threadDiscoveryHandler,
        ));
        $routes->add(new Route(
            'whats-new',
            [HttpMethod::Get],
            new PathTemplate('/whats-new'),
            $threadDiscoveryHandler,
        ));
        $routes->add(new Route(
            'whats-new.mode',
            [HttpMethod::Get],
            new PathTemplate('/whats-new/{mode}', ['mode'=>'new|unread|trending|featured|no-replies|mine|participated|recent']),
            $threadDiscoveryHandler,
        ));
        $routes->add(new Route(
            'search.index',
            [HttpMethod::Get],
            new PathTemplate('/search'),
            new SearchHandler($searchService, $viewerResolver, $basePath, $searchAnalytics),
        ));
        $routes->add(new Route(
            'content-manager.index', [HttpMethod::Get, HttpMethod::Post], new PathTemplate('/content-manager'),
            new ContentManagerHandler($contentManager, $contentManagerProcessor, $users, $viewerResolver, $basePath),
            [$contentManagerCsrf],
        ));
        $routes->add(new Route(
            'content-manager.operation', [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/content-manager/operations/{operationId}', ['operationId'=>'[0-9a-f]{32}']),
            new ContentManagerOperationHandler($contentManager, $contentManagerProcessor, $viewerResolver, $basePath),
            [$contentManagerCsrf],
        ));
        $routes->add(new Route(
            'thread.freshness', [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/threads/{threadId}/freshness', ['threadId'=>'[0-9a-f]{32}']),
            new ThreadFreshnessHandler($freshness, $viewerResolver, $basePath),
            [$freshnessCsrf],
        ));
        $routes->add(new Route(
            'moderation.freshness', [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/moderation/freshness'),
            new ThreadFreshnessReviewHandler($freshness, $viewerResolver, $basePath, $authorizer),
            [$freshnessCsrf],
        ));
        $routes->add(new Route(
            'moderation.freshness.policy', [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/moderation/freshness/policy'),
            new ThreadFreshnessPolicyHandler($freshness, $nodes, $viewerResolver, $basePath, $authorizer),
            [$freshnessCsrf],
        ));
        $routes->add(new Route('editor.preview', [HttpMethod::Post], new PathTemplate('/editor/preview'), new EditorPreviewHandler($editorPreview, $viewerResolver)));
        $routes->add(new Route('editor.spellcheck', [HttpMethod::Post], new PathTemplate('/editor/spellcheck'), new EditorSpellcheckHandler($spellcheck, $viewerResolver)));
        $routes->add(new Route('editor.mention', [HttpMethod::Get], new PathTemplate('/editor/mention'), new EditorMentionLookupHandler($users, $viewerResolver, $basePath, $mentionSuggestions)));
        $routes->add(new Route('editor.quote', [HttpMethod::Get], new PathTemplate('/editor/quote'), new EditorQuoteHandler($quotes, $viewerResolver, $authorizer)));
        $routes->add(new Route('editor.link-preview', [HttpMethod::Post], new PathTemplate('/editor/link-preview'), new EditorLinkPreviewHandler($linkPreviews, $viewerResolver)));
        $routes->add(new Route(
            'account.spellcheck-dictionary', [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/account/spellcheck-dictionary'),
            new SpellcheckDictionaryHandler($spellcheck, $viewerResolver, $basePath),
            [$spellcheckDictionaryCsrf],
        ));
        $routes->add(new Route(
            'forum.attachment.csrf', [HttpMethod::Get], new PathTemplate('/attachments/csrf'),
            new AttachmentCsrfTokenHandler($viewerResolver), [$attachmentCsrf],
        ));
        $routes->add(new Route(
            'forum.attachment.stage', [HttpMethod::Post], new PathTemplate('/forums/{forumId}/attachments'),
            new AttachmentStageHandler($attachmentServices, $viewerResolver, new VerifiedUploadedAttachmentReader()), [$attachmentCsrf],
        ));
        $routes->add(new Route(
            'forum.attachment.finalize', [HttpMethod::Post], new PathTemplate('/attachments/{attachmentId}/finalize'),
            new AttachmentFinalizeHandler($attachmentServices, $viewerResolver), [$attachmentCsrf],
        ));
        $routes->add(new Route(
            'forum.attachment.download', [HttpMethod::Get], new PathTemplate('/attachments/{attachmentId}'),
            new AttachmentDownloadHandler($attachmentServices, $viewerResolver, new AttachmentDownloadResponseFactory()),
        ));

        $routes->add(new Route(
            'interactions.csrf', [HttpMethod::Get], new PathTemplate('/account/interactions/csrf'),
            new InteractionCsrfTokenHandler($viewerResolver), [$interactionCsrf],
        ));
        $routes->add(new Route(
            'post.reactions', [HttpMethod::Get, HttpMethod::Post, HttpMethod::Put, HttpMethod::Delete], new PathTemplate('/posts/{postId}/reactions'),
            new PostReactionHandler($socialInteractions, $viewerResolver), [$interactionCsrf],
        ));
        $routes->add(new Route(
            'post.bookmark', [HttpMethod::Post, HttpMethod::Put, HttpMethod::Delete], new PathTemplate('/posts/{postId}/bookmark'),
            new PostBookmarkHandler($socialInteractions, $viewerResolver), [$interactionCsrf],
        ));
        $routes->add(new Route(
            'account.bookmarks', [HttpMethod::Get], new PathTemplate('/account/bookmarks'),
            new BookmarkListHandler($socialInteractions, $viewerResolver, $basePath), [$interactionCsrf],
        ));
        $routes->add(new Route(
            'account.reactions', [HttpMethod::Get], new PathTemplate('/account/reactions'),
            new ReactionReceivedHandler($socialInteractions, $viewerResolver, $basePath), [$interactionCsrf],
        ));
        $routes->add(new Route(
            'account.watched.index', [HttpMethod::Get], new PathTemplate('/account/watched'),
            new WatchedContentHandler(
                $discussionState,
                $nodes,
                $threads,
                $viewerResolver,
                $authorizer,
                $basePath,
                new DateTimeZone($config->requireString('site.timezone')),
                null,
            ),
        ));
        $routes->add(new Route(
            'account.watched.threads', [HttpMethod::Get], new PathTemplate('/account/watched/threads'),
            new WatchedContentHandler(
                $discussionState,
                $nodes,
                $threads,
                $viewerResolver,
                $authorizer,
                $basePath,
                new DateTimeZone($config->requireString('site.timezone')),
                true,
            ),
        ));
        $routes->add(new Route(
            'account.watched.forums', [HttpMethod::Get], new PathTemplate('/account/watched/forums'),
            new WatchedContentHandler(
                $discussionState,
                $nodes,
                $threads,
                $viewerResolver,
                $authorizer,
                $basePath,
                new DateTimeZone($config->requireString('site.timezone')),
                false,
            ),
        ));
        $routes->add(new Route(
            'account.relationships', [HttpMethod::Get], new PathTemplate('/account/relationships'),
            new RelationshipAccountHandler(
                $socialRelationshipReader,
                $viewerResolver,
                $basePath,
                new DateTimeZone($config->requireString('site.timezone')),
                new ProfileDirectoryReader($database),
                $accessPolicy,
            ),
        ));
        $routes->add(new Route(
            'user.follow', [HttpMethod::Post, HttpMethod::Put, HttpMethod::Delete], new PathTemplate('/users/{userId}/follow'),
            new UserRelationshipHandler($socialInteractions, $viewerResolver, false), [$interactionCsrf],
        ));
        $routes->add(new Route(
            'user.ignore', [HttpMethod::Post, HttpMethod::Put, HttpMethod::Delete], new PathTemplate('/users/{userId}/ignore'),
            new UserRelationshipHandler($socialInteractions, $viewerResolver, true), [$interactionCsrf],
        ));

        $routes->add(new Route(
            'profile-activity.csrf', [HttpMethod::Get], new PathTemplate('/account/profile-activity/csrf'),
            new ProfileActivityCsrfTokenHandler($viewerResolver), [$profileActivityCsrf],
        ));
        $routes->add(new Route(
            'profile.posts', [HttpMethod::Get, HttpMethod::Post], new PathTemplate('/users/{userId}/profile-posts'),
            new ProfilePostsHandler($profileActivity, $viewerResolver), [$profileActivityCsrf],
        ));
        $routes->add(new Route(
            'profile.comments', [HttpMethod::Get, HttpMethod::Post], new PathTemplate('/profile-posts/{profilePostId}/comments'),
            new ProfileCommentsHandler($profileActivity, $viewerResolver), [$profileActivityCsrf],
        ));
        $routes->add(new Route(
            'profile.reactions', [HttpMethod::Get, HttpMethod::Post, HttpMethod::Put, HttpMethod::Delete], new PathTemplate('/profile-posts/{profilePostId}/reactions'),
            new ProfilePostReactionHandler($profileActivity, $viewerResolver), [$profileActivityCsrf],
        ));
        $routes->add(new Route(
            'profile.post.delete', [HttpMethod::Delete], new PathTemplate('/profile-posts/{profilePostId}'),
            new ProfileActivityDeleteHandler($profileActivity, $viewerResolver, false), [$profileActivityCsrf],
        ));
        $routes->add(new Route(
            'profile.comment.delete', [HttpMethod::Delete], new PathTemplate('/profile-comments/{commentId}'),
            new ProfileActivityDeleteHandler($profileActivity, $viewerResolver, true), [$profileActivityCsrf],
        ));
        $routes->add(new Route(
            'account.avatar', [HttpMethod::Get], new PathTemplate('/account/avatar'),
            new AccountAvatarHandler($users, $mediaService, $viewerResolver),
        ));
        $routes->add(new Route(
            'account.identity', [HttpMethod::Get], new PathTemplate('/account/identity'),
            new AccountIdentityHandler($users, $viewerResolver),
        ));
        $routes->add(new Route(
            'account.public-profile', [HttpMethod::Get], new PathTemplate('/account/public-profile'),
            new AccountPublicProfileHandler($users, $viewerResolver, $basePath),
        ));
        $routes->add(new Route(
            'account.profile-settings', [HttpMethod::Get, HttpMethod::Post], new PathTemplate('/account/profile'),
            new ProfileSettingsHandler($users, $profileService, $mediaService, $viewerResolver, $basePath),
            [$profileSettingsCsrf],
        ));
        $routes->add(new Route(
            'account.profile-activity', [HttpMethod::Get, HttpMethod::Post, HttpMethod::Put], new PathTemplate('/account/profile-activity'),
            new ProfileActivitySettingsHandler($profileActivity, $viewerResolver, $basePath), [$profileActivityCsrf],
        ));
        $routes->add(new Route(
            'activity.feed', [HttpMethod::Get], new PathTemplate('/activity'),
            new ActivityFeedHandler(
                $activityFeed,
                $viewerResolver,
                $basePath,
                new DateTimeZone($config->requireString('site.timezone')),
            ),
        ));
        $routes->add(new Route(
            'activity.profile-posts', [HttpMethod::Get], new PathTemplate('/activity/profile-posts'),
            new ActivityFeedHandler(
                $activityFeed,
                $viewerResolver,
                $basePath,
                new DateTimeZone($config->requireString('site.timezone')),
                [ActivityFeedType::ProfilePostCreated],
                'Yeni profil gönderileri',
                'Erişebildiğin üyelerin en yeni profil gönderileri.',
                '/activity/profile-posts',
            ),
        ));

        $routes->add(new Route(
            'account.discipline', [HttpMethod::Get], new PathTemplate('/account/discipline'),
            new DisciplineAccountHandler($discipline, $disciplineAccountViewerResolver, $basePath, $database),
            [$accountSessionCsrf],
        ));
        $routes->add(new Route(
            'account.discipline.appeal', [HttpMethod::Post], new PathTemplate('/account/discipline/{action_id}/appeal', ['action_id'=>'[a-f0-9]{32}']),
            new DisciplineAccountHandler($discipline, $disciplineAccountViewerResolver, $basePath, $database),
            [$accountSessionCsrf],
        ));

        $routes->add(new Route(
            'account.notifications',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/account/notifications'),
            new NotificationInboxHandler(
                $notificationInbox,
                $viewerResolver,
                $basePath,
                new DateTimeZone($config->requireString('site.timezone')),
            ),
            [$notificationInboxCsrf],
        ));
        $routes->add(new Route(
            'account.notifications.realtime', [HttpMethod::Get], new PathTemplate('/account/notifications/realtime'),
            new NotificationRealtimeHandler(
                $notificationRealtime,
                $viewerResolver,
                $basePath,
                $realtimeMode,
                $config->requireInt('realtime.poll_interval_ms'),
                $config->requireInt('realtime.hidden_poll_interval_ms'),
                min(100, $config->requireInt('realtime.poll_limit')),
                $websocketPath,
                $notificationInbox,
            ),
        ));
        $routes->add(new Route(
            'account.notifications.realtime.sse', [HttpMethod::Get], new PathTemplate('/account/notifications/realtime/sse'),
            new NotificationRealtimeSseHandler(
                $notificationRealtime,
                $viewerResolver,
                min(100, $config->requireInt('realtime.poll_limit')),
                $config->requireInt('realtime.sse_retry_ms'),
                $notificationInbox,
            ),
        ));

        $routes->add(new Route(
            'account.notification-settings',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/account/notification-settings'),
            new NotificationSettingsHandler($notificationSound, $viewerResolver, $basePath),
            [$notificationSoundCsrf],
        ));
        $routes->add(new Route(
            'notification-sound.csrf', [HttpMethod::Get], new PathTemplate('/account/notification-sound/csrf'),
            new NotificationSoundCsrfTokenHandler($viewerResolver), [$notificationSoundCsrf],
        ));
        $routes->add(new Route(
            'account.notification-sound', [HttpMethod::Get, HttpMethod::Put], new PathTemplate('/account/notification-sound'),
            new NotificationSoundSettingsHandler($notificationSound, $viewerResolver, $basePath), [$notificationSoundCsrf],
        ));
        $routes->add(new Route(
            'account.notification-sound.category', [HttpMethod::Put, HttpMethod::Delete],
            new PathTemplate('/account/notification-sound/categories/{categoryKey}', ['categoryKey' => '[a-z][a-z0-9_.-]{1,95}']),
            new NotificationSoundCategoryHandler($notificationSound, $viewerResolver), [$notificationSoundCsrf],
        ));

        $routes->add(new Route(
            'members.online',
            [HttpMethod::Get],
            new PathTemplate('/members/online'),
            new OnlineUsersHandler(
                $presence,
                $viewerResolver,
                $basePath,
                new ProfileDirectoryReader($database),
            ),
        ));
        $routes->add(new Route(
            'forum.stats',
            [HttpMethod::Get],
            new PathTemplate('/stats'),
            new ForumStatsHandler($forumStats, $presence, $viewerResolver, $basePath),
        ));
        $routes->add(new Route(
            'account.presence.heartbeat',
            [HttpMethod::Post],
            new PathTemplate('/account/presence/heartbeat'),
            new PresenceHeartbeatHandler($viewerResolver, $presence, $presenceGuard),
        ));
        $routes->add(new Route(
            'account.presence',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/account/presence'),
            new PresencePreferenceHandler($viewerResolver, $presence, $presenceGuard),
        ));

        $routes->add(new Route(
            'members.staff',
            [HttpMethod::Get],
            new PathTemplate('/members/staff'),
            new StaffDirectoryHandler(new ProfileDirectoryReader($database), $viewerResolver, $basePath, $authorizer),
        ));
        $routes->add(new Route('members.index', [HttpMethod::Get], new PathTemplate('/members'), new MemberDirectoryHandler(new ProfileDirectoryReader($database), $viewerResolver, $basePath, $authorizer)));
        $routes->add(new Route('members.leaderboard', [HttpMethod::Get], new PathTemplate('/members/leaderboard'), new MemberLeaderboardHandler(new MemberRankingReader($database), $viewerResolver, $basePath)));
        // Register the same-origin preview endpoint before the generic profile route.
        // The endpoint must remain part of every release that ships the shared card script.
        $routes->add(new Route(
            'members.hover-card',
            [HttpMethod::Get],
            new PathTemplate('/members/{username}/card'),
            new MemberHoverCardHandler(
                $users,
                $profileService,
                $accessPolicy,
                $viewerResolver,
                new ProfileDirectoryReader($database),
                $basePath,
                $socialRepository,
                $trophyRepository,
                $authorizer,
            ),
        ));
        $routes->add(new Route(
            'members.profile',
            [HttpMethod::Get],
            new PathTemplate('/members/{username}', ['username' => '(?!(?i:leaderboard|online|staff)$)[^/]+']),
            $profilePage,
        ));
        $routes->add(new Route(
            'members.profile-content',
            [HttpMethod::Get],
            new PathTemplate('/members/{username}/content/{kind}', ['kind'=>'threads|posts']),
            new ProfileContentHandler(
                $users,
                $profileService,
                $viewerResolver,
                $profileForumContent,
                $basePath,
                new DateTimeZone($config->requireString('site.timezone')),
                new ProfileDirectoryReader($database),
                $accessPolicy,
            ),
        ));
        $routes->add(new Route('members.avatar', [HttpMethod::Get], new PathTemplate('/members/{username}/avatar'), new ProfileMediaHandler($users, $mediaService, $viewerResolver, ProfileMediaKind::Avatar)));
        $routes->add(new Route('members.banner', [HttpMethod::Get], new PathTemplate('/members/{username}/banner'), new ProfileMediaHandler($users, $mediaService, $viewerResolver, ProfileMediaKind::Banner)));
        $routes->add(new Route('members.music', [HttpMethod::Get], new PathTemplate('/members/{username}/music'), new ProfileMusicHandler($users, $musicService, $viewerResolver)));
        $routes->add(new Route(
            'profiles.custom', [HttpMethod::Get], new PathTemplate('/u/{slug}'),
            new CustomProfileUrlHandler($profileUrlService, $users, $profileService, $viewerResolver, $profilePage, $basePath),
        ));
        $routes->add(new Route(
            'analytics.dashboard',
            [HttpMethod::Get],
            new PathTemplate('/admin/analytics'),
            new ForumAnalyticsHandler($forumAnalytics, $viewerResolver, $basePath, $authorizer),
        ));
        $routes->add(new Route(
            'analytics.content',
            [HttpMethod::Get],
            new PathTemplate('/admin/analytics/content'),
            new ContentEngagementHandler($contentEngagement, $viewerResolver, $basePath, $authorizer),
        ));
        $routes->add(new Route(
            'analytics.operations',
            [HttpMethod::Get],
            new PathTemplate('/admin/analytics/operations'),
            new OperationsAnalyticsHandler($operationsAnalytics, $viewerResolver, $basePath, $authorizer),
        ));
        $routes->add(new Route(
            'analytics.commerce',
            [HttpMethod::Get],
            new PathTemplate('/admin/analytics/commerce'),
            new CommerceAnalyticsHandler($commerceAnalytics, $viewerResolver, $basePath, $authorizer),
        ));
        $routes->add(new Route(
            'analytics.reports',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/admin/analytics/reports'),
            new AnalyticsReportBuilderHandler($analyticsReports, $viewerResolver, $basePath, $authorizer),
            [$analyticsReportCsrf],
        ));
        $routes->add(new Route(
            'analytics.reports.export',
            [HttpMethod::Get],
            new PathTemplate('/admin/analytics/reports/export'),
            new AnalyticsReportExportHandler($analyticsReports, $viewerResolver),
        ));
        $routes->add(new Route(
            'admin.dashboard',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/admin'),
            new AdminDashboardHandler($adminInformation, $viewerResolver, $authorizer, $basePath),
            [$adminNavigationCsrf],
        ));
        $routes->add(new Route(
            'admin.sidebar-navigation',
            [HttpMethod::Get],
            new PathTemplate('/admin/sidebar-navigation'),
            new AdminSidebarNavigationHandler($adminInformation, $viewerResolver, $basePath),
        ));
        $routes->add(new Route(
            'admin.navigation',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/admin/navigation'),
            new PublicNavigationHandler($publicNavigation, $viewerResolver, $basePath, $authorizer),
            [$publicNavigationCsrf],
        ));
        foreach (AdminCommunitySection::cases() as $adminSection) {
            $routes->add(new Route(
                'admin.community.' . $adminSection->value,
                [HttpMethod::Get, HttpMethod::Post],
                new PathTemplate($adminSection->path()),
                new AdminCommunityHandler(
                    $adminCommunity,
                    $viewerResolver,
                    $basePath,
                    $adminSection,
                    $this->projectRoot,
                    $nodes,
                    $forumMetadata,
                    $authorizer,
                    $forumMetadataAudit,
                ),
                [$adminCommunityCsrf],
            ));
        }
        $routes->add(new Route(
            'admin.tags',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/admin/tags'),
            new AdminTagSeoHandler(
                $tagSeoContent,
                $viewerResolver,
                $basePath,
                $authorizer,
                new CoreAuditRecorder($database, new DatabaseAuditEventStore($database)),
            ),
            [$adminCommunityCsrf],
        ));
        $routes->add(new Route(
            'admin.modules',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/admin/modules'),
            new AdminModuleManagerHandler($firstPartyModuleService, $viewerResolver, $basePath, $authorizer),
            [$moduleManagerCsrf],
        ));
        $routes->add(new Route(
            'admin.integrations',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/admin/integrations'),
            new SystemIntegrationHandler(
                $systemIntegrations,
                $viewerResolver,
                $basePath,
                $authorizer,
                new DiscordIntegrationAdminService($config, $secretStore, new DiscordBotApiClient()),
            ),
            [$systemIntegrationCsrf],
        ));
        $routes->add(new Route(
            'admin.system.operations',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/admin/system/operations'),
            new SystemOperationsHandler(
                $systemOperations,
                $viewerResolver,
                $authorizer,
                $basePath,
                $this->projectRoot . '/storage/update/incoming',
            ),
            [$systemOperationsCsrf],
        ));
        $routes->add(new Route(
            'appearance.guide',
            [HttpMethod::Get],
            new PathTemplate('/admin/appearance'),
            new AppearanceGuideHandler($appearanceGuide, $viewerResolver, $authorizer, $basePath),
        ));
        $routes->add(new Route(
            'appearance.background.manage',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/admin/appearance/background'),
            new SiteBackgroundManageHandler($database, $viewerResolver, $authorizer, $basePath, $storage),
            [$themeCsrf],
        ));
        $routes->add(new Route(
            'appearance.brand.logo',
            [HttpMethod::Get],
            new PathTemplate('/site-brand-logo/{filename}', ['filename' => '[a-f0-9]{64}\\.(?:jpg|png|webp)']),
            new SiteBrandLogoHandler($storage),
        ));
        $routes->add(new Route(
            'appearance.background.image',
            [HttpMethod::Get],
            new PathTemplate('/site-background-image/{filename}', ['filename' => '[a-f0-9]{64}\\.(?:jpg|png|webp)']),
            new SiteBackgroundImageHandler($storage),
        ));
        $routes->add(new Route(
            'appearance.background.css',
            [HttpMethod::Get],
            new PathTemplate('/site-background.css'),
            new SiteBackgroundCssHandler($database),
        ));
        $routes->add(new Route(
            'appearance.layout.builder',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/admin/appearance/layout'),
            new LayoutBuilderHandler($layoutBuilder, $viewerResolver, $authorizer, $basePath),
            [$layoutBuilderCsrf],
        ));
        $routes->add(new Route(
            'appearance.layout.export',
            [HttpMethod::Get],
            new PathTemplate('/admin/appearance/layout/export.json'),
            new LayoutBuilderExportHandler($layoutBuilder, $viewerResolver),
        ));
        $routes->add(new Route(
            'appearance.themes.manage',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/admin/appearance/themes'),
            new ThemeManageHandler($themeService, $viewerResolver, $authorizer, $basePath),
            [$themeCsrf],
        ));
        $routes->add(new Route(
            'appearance.theme.asset.css',
            [HttpMethod::Get],
            new PathTemplate(
                '/theme-assets/{themeKey}/{revisionId}/custom.css',
                ['themeKey'=>'[a-z][a-z0-9._-]{1,63}','revisionId'=>'[a-f0-9]{32}'],
            ),
            new ThemeAssetHandler($themeAssets, 'css'),
        ));
        $routes->add(new Route(
            'appearance.theme.asset.js',
            [HttpMethod::Get],
            new PathTemplate(
                '/theme-assets/{themeKey}/{revisionId}/custom.js',
                ['themeKey'=>'[a-z][a-z0-9._-]{1,63}','revisionId'=>'[a-f0-9]{32}'],
            ),
            new ThemeAssetHandler($themeAssets, 'js'),
        ));
        $routes->add(new Route(
            'advertising.click',
            [HttpMethod::Get],
            new PathTemplate('/ads/click/{campaignId}', ['campaignId'=>'[0-9a-f]{32}']),
            new AdvertisingClickHandler(
                $advertising,
                $viewerResolver,
                $basePath,
                strtolower((string) parse_url(RuntimeCanonicalUrlResolver::resolve($config->requireString('routing.canonical_url')), PHP_URL_SCHEME)) === 'https',
            ),
        ));
        $routes->add(new Route(
            'advertising.manage',
            [HttpMethod::Get, HttpMethod::Post],
            new PathTemplate('/admin/advertising'),
            new AdvertisingManageHandler($advertising,$viewerResolver,$basePath),
            [$advertisingCsrf],
        ));

        $routes->add(new Route(
            'account.profile-url', [HttpMethod::Get, HttpMethod::Post], new PathTemplate('/account/profile-url'),
            new ProfileUrlSettingsHandler($profileUrlService, $viewerResolver, $basePath, $authorizer), [$this->csrfMiddleware($config, 'profile-url')],
        ));

        return new Router(
            $routes,
            $basePath,
            [
                new MaintenanceModeMiddleware($config, $viewerResolver, $authorizer, $basePath),
                new StaffShortcutsMiddleware($viewerResolver, $authorizer, $basePath),
                new AdminAccessMiddleware(
                    $viewerResolver,
                    $authorizer,
                    AdminNavigationRegistry::withCoreDefaults($authorizer),
                    $basePath,
                ),
                $firstPartyModuleRouteMiddleware,
                $moduleEasterEggMiddleware,
                $moduleAdvertisingMiddleware,
                $moduleAnalyticsMiddleware,
                new PublicErrorResponseMiddleware($basePath),
            ],
            new ApiV1RoutingErrorResponder(new PublicRoutingErrorResponder($basePath)),
        );
    }

    public function createWebhookPlatform(): WebhookPlatformService
    {
        $config=$this->config();
        $database=$this->database($config);
        $secretStore=new EncryptedFileSecretStore(
            $this->projectPath($config->requireString('security.secret_store_path')),
            new SecretCipher($this->masterKey($config)),
        );
        $runtime=new AdvancedRuntimeFactory($config,$database,$secretStore,$this->projectRoot);

        return new WebhookPlatformService(
            new DatabaseWebhookRepository($database),
            new WebhookSecretManager($secretStore),
            new WebhookDestinationPolicy(new NativeHostAddressResolver()),
            $runtime->queueDriver(),
        );
    }

    public function createWebhookWorker(): WebhookWorker
    {
        $config=$this->config();
        $database=$this->database($config);
        $secretStore=new EncryptedFileSecretStore(
            $this->projectPath($config->requireString('security.secret_store_path')),
            new SecretCipher($this->masterKey($config)),
        );
        $runtime=new AdvancedRuntimeFactory($config,$database,$secretStore,$this->projectRoot);
        $repository=new DatabaseWebhookRepository($database);
        $secrets=new WebhookSecretManager($secretStore);
        $destinations=new WebhookDestinationPolicy(new NativeHostAddressResolver());
        $queue=$runtime->queueDriver();

        return new WebhookWorker(
            $queue,
            new WebhookDeliveryJobHandler(
                $repository,
                $secrets,
                $destinations,
                new PinnedHttpsWebhookTransport(),
                $queue,
            ),
        );
    }

    public function createSearchIndexWorker(): SearchIndexWorker
    {
        $config = $this->config();
        $database = $this->database($config);
        $sources = CoreSearchContentSources::create($database);
        $lifecycle = new SearchIndexLifecycleService(
            new NativeDatabaseSearchDriver($database),
            $sources,
            new DatabaseSearchIndexChangeStore($database),
        );

        return new SearchIndexWorker($lifecycle, $sources);
    }

    public function createCommunityStaffLifecycleService(): CommunityStaffLifecycleService
    {
        return new CommunityStaffLifecycleService($this->database($this->config()));
    }

    public function decorateLegacyEasterEgg(Request $request, Response $response): Response
    {
        $config = $this->config();
        $database = $this->database($config);
        $secretStore = new EncryptedFileSecretStore(
            $this->projectPath($config->requireString('security.secret_store_path')),
            new SecretCipher($this->masterKey($config)),
        );
        $runtime = new AdvancedRuntimeFactory($config, $database, $secretStore, $this->projectRoot);
        $users = new DatabaseUserRepository($database);
        $sessions = new AuthSessionManager(
            $runtime->sessionStore(),
            new DatabaseCredentialStore($database),
            $config->requireInt('authentication.session.ttl_seconds'),
        );
        $viewerResolver = new AuthSessionProfileViewerResolver(
            $sessions,
            $users,
            $config->requireString('authentication.session.cookie_name'),
            new DatabaseDisciplineAuthenticationAvailability($database),
        );
        $authorizer = $this->permissionAuthorizer($database);
        $basePath = new BasePath(parse_url(
            RuntimeCanonicalUrlResolver::resolve($config->requireString('routing.canonical_url')),
            PHP_URL_PATH,
        ) ?: '');
        $service = new EasterEggService(
            $database,
            new DatabaseEasterEggRepository($database),
            $authorizer,
            new CoreAuditRecorder($database, new DatabaseAuditEventStore($database)),
        );
        $middleware = new EasterEggMiddleware(
            $service,
            $viewerResolver,
            new DatabaseUserAccessAssignmentProvider($database),
            $basePath,
            new EasterEggRenderer(),
        );
        $moduleRegistry = FirstPartyModuleRegistry::withCoreDefaults();
        $moduleRepository = new DatabaseFirstPartyModuleRepository($database);
        $moduleMiddleware = new FirstPartyModuleConditionalMiddleware(
            'easter-egg',
            $moduleRegistry,
            $moduleRepository,
            $middleware,
        );
        $routed = $request->withAttribute(Router::ATTRIBUTE_ROUTE_NAME, 'legacy.path');

        return $moduleMiddleware->process(
            $routed,
            new CallableRequestHandler(static fn (Request $_request): Response => $response),
        );
    }

    public function contentSecurityPolicy(): string
    {
        $sources = ["'self'"];
        foreach ($this->externalMusicPolicy($this->config())->allowedHosts() as $host) $sources[] = 'https://' . $host;
        return "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; "
            . "img-src 'self' data: https:; media-src " . implode(' ', $sources) . "; connect-src 'self'; "
            . "object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'";
    }

    public function decorateAuthenticationRequired(Request $request, Response $response): Response
    {
        return (new AuthenticationRequiredResponseDecorator($this->basePath($this->config())))
            ->decorate($request, $response);
    }

    /** Apply staff shortcuts to standard HTML pages handled by the sibling app factories. */
    public function decorateStaffShortcuts(Request $request, Response $response, bool $handledByWeb = false): Response
    {
        $contentType = $response->headers()->first('Content-Type') ?? '';
        $body = $response->body();
        // The primary router already runs StaffShortcutsMiddleware. Keep the
        // front controller decorator for sibling applications only, while
        // still completing an ACP sidebar that was rendered without a viewer.
        $hasStaffNavigation = !$handledByWeb && StaffShortcutsMiddleware::hasUtilityNavigation($body);
        $hasAdminNavigation = str_contains($body, 'data-acp-navigation-list')
            && !str_contains($body, 'data-acp-navigation-fallback="true"');
        if (!str_contains(strtolower($contentType), 'text/html') || (!$hasStaffNavigation && !$hasAdminNavigation)) {
            return $response;
        }

        try {
            $config = $this->config();
            $database = $this->database($config);
            $masterKey = $this->masterKey($config);
            $secretStore = new EncryptedFileSecretStore(
                $this->projectPath($config->requireString('security.secret_store_path')),
                new SecretCipher($masterKey),
            );
            $runtime = new AdvancedRuntimeFactory($config, $database, $secretStore, $this->projectRoot);
            $credentials = new DatabaseCredentialStore($database);
            $users = new DatabaseUserRepository($database);
            $sessions = new AuthSessionManager(
                $runtime->sessionStore(),
                $credentials,
                $config->requireInt('authentication.session.ttl_seconds'),
                index: new DatabaseAuthSessionIndex($database),
            );
            $viewerResolver = new AuthSessionProfileViewerResolver(
                $sessions,
                $users,
                $config->requireString('authentication.session.cookie_name'),
                new DatabaseDisciplineAuthenticationAvailability($database),
            );
            $authorizer = $this->permissionAuthorizer($database);
            $middleware = new StaffShortcutsMiddleware(
                $viewerResolver,
                $authorizer,
                $this->basePath($config),
            );
            $decorated = $middleware->process(
                $request,
                new CallableRequestHandler(static fn (Request $_request): Response => $response),
            );
            if (!$hasAdminNavigation) {
                return $decorated;
            }

            $actorId = $viewerResolver->resolve($request);
            $navigation = ProfileHtml::adminNavigationFallback(
                $actorId,
                $authorizer,
                $this->basePath($config),
            );
            $content = $decorated->body();
            $content = preg_replace_callback(
                '/(<div\b(?=[^>]*\bdata-acp-navigation-list\b)(?=[^>]*\baria-busy="true")[^>]*>)(?:<p\b[^>]*>.*?<\/p>)?(?:<div\b[^>]*class="acp-app-nav-skeleton"[^>]*>.*?<\/div>)?<\/div>/s',
                static function (array $match) use ($navigation): string {
                    $rendered = $navigation !== ''
                        ? $navigation
                        : '<p class="acp-app-nav-loading" role="status">Yönetim menüsü bu hesap için kullanılamıyor.</p>';
                    $opening = preg_replace('/\baria-busy="true"/', 'aria-busy="false" data-acp-navigation-fallback="true"', $match[1]) ?? $match[1];
                    return $opening . $rendered . '</div>';
                },
                $content,
                1,
            ) ?? $content;
            if ($content !== $decorated->body() && $navigation !== '') {
                $content = preg_replace_callback(
                    '/<input\b(?=[^>]*\bdata-acp-navigation-search\b)[^>]*>/i',
                    static fn (array $match): string => preg_replace('/\sdisabled(?:="disabled")?/i', '', $match[0]) ?? $match[0],
                    $content,
                    1,
                ) ?? $content;
            }

            return new Response($content, $decorated->status(), $decorated->headers());
        } catch (Throwable $failure) {
            // An auxiliary navigation lookup must not break a sibling page or
            // leave previously rendered actor-specific links in its response.
            error_log('Forwext global staff shortcut decoration unavailable (' . $failure::class . ').');
            return StaffShortcutsMiddleware::failClosed($response);
        }
    }

    private function permissionAuthorizer(DatabaseConnection $database): PermissionAuthorizer
    {
        return new PermissionAuthorizer(
            new PermissionEngine(new DatabasePermissionRuleRepository($database)),
            new DatabaseUserAccessAssignmentProvider($database),
        );
    }

    private function trustedProxyResolver(ConfigRepository $config): TrustedProxyResolver
    {
        return new TrustedProxyResolver(
            new CidrSet($this->configStringList($config, 'routing.trusted_proxies')),
            new CidrSet($this->configStringList($config, 'routing.cloudflare_proxies')),
        );
    }

    /** @return list<string> */
    private function configStringList(ConfigRepository $config, string $key): array
    {
        $value = $config->get($key, []);
        if (!is_array($value)) {
            throw new RuntimeException('Configuration "' . $key . '" must be a string list.');
        }

        $items = [];
        foreach ($value as $item) {
            if (!is_string($item) || trim($item) === '') {
                throw new RuntimeException('Configuration "' . $key . '" contains an invalid list item.');
            }
            $items[] = trim($item);
        }

        return $items;
    }

    private function config(): ConfigRepository
    {
        return (new ConfigLoader())->load($this->projectRoot . '/config/defaults.php', $this->projectRoot . '/config/generated.php');
    }

    private function database(ConfigRepository $config): DatabaseConnection
    {
        $secrets = new EncryptedFileSecretStore(
            $this->projectPath($config->requireString('security.secret_store_path')),
            new SecretCipher($this->masterKey($config)),
        );
        $password = $secrets->get($config->requireString('database.password_secret'));
        if ($password === null) throw new RuntimeException('Database password secret is unavailable.');
        $socket = $config->get('database.unix_socket');
        if ($socket !== null && !is_string($socket)) throw new RuntimeException('Database unix socket configuration is invalid.');
        return (new PdoConnectionFactory())->create(new DatabaseConfig(
            $config->requireString('database.host'), $config->requireInt('database.port'), $config->requireString('database.name'),
            $config->requireString('database.username'), $password, $config->requireString('database.charset'),
            $config->requireInt('database.connect_timeout_seconds'), $socket,
        ));
    }

    private function realtimeMode(ConfigRepository $config): RealtimeMode
    {
        try {
            return RealtimeMode::from($config->requireString('realtime.mode'));
        } catch (\ValueError $exception) {
            throw new RuntimeException('Configured realtime mode is invalid.', previous: $exception);
        }
    }

    private function realtimeWebsocketPath(ConfigRepository $config): ?string
    {
        $path = $config->get('realtime.websocket_path');
        if ($path === null || $path === '') return null;
        if (!is_string($path) || !str_starts_with($path, '/') || str_starts_with($path, '//') || str_contains($path, '?') || str_contains($path, '#')) {
            throw new RuntimeException('Realtime websocket path must be a same-origin absolute path.');
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $path) === 1) throw new RuntimeException('Realtime websocket path contains control characters.');
        foreach (explode('/', trim($path, '/')) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') throw new RuntimeException('Realtime websocket path contains an ambiguous segment.');
        }
        return $path;
    }

    private function mailTransport(ConfigRepository $config, SecretStore $secrets): MailTransport
    {
        $driver = $config->requireString('mail.driver');
        if ($driver === 'disabled') {
            return new DisabledMailTransport();
        }

        $fromRaw = $config->get('mail.from_address');
        $fromName = $config->requireString('mail.from_name');
        if (!is_string($fromRaw) || trim($fromRaw) === '' || trim($fromName) === '') {
            return new DisabledMailTransport();
        }

        try {
            $from = EmailAddress::fromString($fromRaw);
        } catch (InvalidArgumentException) {
            return new DisabledMailTransport();
        }

        if ($driver === 'php_mail') {
            return new NativePhpMailTransport($from, $fromName);
        }
        if ($driver !== 'smtp') {
            throw new RuntimeException('Mail driver is invalid.');
        }

        $host = $config->get('mail.smtp.host');
        $username = $config->get('mail.smtp.username');
        if (!is_string($host) || trim($host) === '') {
            return new DisabledMailTransport();
        }
        if ($username !== null && !is_string($username)) {
            return new DisabledMailTransport();
        }
        $username = is_string($username) && trim($username) !== '' ? trim($username) : null;

        $password = null;
        if ($username !== null) {
            $password = $secrets->get($config->requireString('mail.smtp.password_secret'));
            if (!is_string($password) || $password === '') {
                return new DisabledMailTransport();
            }
        }

        try {
            return new NativeSmtpTransport(
                trim($host),
                $config->requireInt('mail.smtp.port'),
                $config->requireString('mail.smtp.encryption'),
                $username,
                $password,
                $from,
                $fromName,
                $config->requireInt('mail.smtp.timeout_seconds'),
            );
        } catch (InvalidArgumentException) {
            return new DisabledMailTransport();
        }
    }

    private function registrationPolicy(ConfigRepository $config): RegistrationPolicy
    {
        $mode = RegistrationMode::tryFrom($config->requireString('registration.mode'));
        if ($mode === null) {
            throw new RuntimeException('Registration mode is invalid.');
        }

        $rawDocuments = $config->get('registration.legal_documents', []);
        if (!is_array($rawDocuments)) {
            throw new RuntimeException('Registration legal-document configuration must be an array.');
        }

        $documents = [];
        foreach ($rawDocuments as $key => $rawDocument) {
            if (!is_array($rawDocument)) {
                throw new RuntimeException('Registration legal-document entries must be arrays.');
            }
            $type = $rawDocument['type'] ?? (is_string($key) ? $key : null);
            $version = $rawDocument['version'] ?? null;
            $contentSha256 = $rawDocument['content_sha256'] ?? null;
            if (!is_string($type) || !is_string($version) || !is_string($contentSha256)) {
                throw new RuntimeException('Registration legal-document entries are incomplete.');
            }
            $documents[] = new LegalDocumentRequirement($type, $version, $contentSha256);
        }

        return new RegistrationPolicy(
            $mode,
            $config->requireBool('registration.email_verification_required'),
            $config->requireBool('registration.captcha.required'),
            $documents,
            $config->requireInt('registration.rate_limit.ip_attempts'),
            $config->requireInt('registration.rate_limit.email_attempts'),
            $config->requireInt('registration.rate_limit.window_seconds'),
            $config->requireInt('registration.email_verification_ttl_seconds'),
        );
    }










































    private function csrfMiddleware(ConfigRepository $config, string $purpose, ?string $context = null): CsrfMiddleware
    {
        $context ??= 'forwext.csrf.' . $purpose . '.v1';
        $derived = hash_hmac('sha256', $context, $this->masterKey($config)->bytesForCrypto(), true);
        return new CsrfMiddleware(
            new CsrfTokenManager(SecretKey::fromBase64(base64_encode($derived)), $config->requireInt('http_security.csrf.token_ttl_seconds')),
            $purpose,
            $config->requireString('http_security.csrf.cookie_name'),
            true,
            $config->requireInt('http_security.csrf.cookie_max_age'),
        );
    }

    private function masterKey(ConfigRepository $config): SecretKey
    {
        return (new EnvironmentOrFileSecretKeyProvider(
            $this->projectPath($config->requireString('security.master_key_file')),
            $config->requireString('security.master_key_environment'),
        ))->load();
    }

    private function advertisingFrequencyKey(ConfigRepository $config): SecretKey
    {
        $derived=hash_hmac(
            'sha256',
            'forwext.advertising.frequency.v1',
            $this->masterKey($config)->bytesForCrypto(),
            true,
        );
        return SecretKey::fromBase64(base64_encode($derived));
    }

    private function analyticsPrivacyKey(ConfigRepository $config): SecretKey
    {
        $derived=hash_hmac(
            'sha256',
            'forwext.analytics.privacy.v1',
            $this->masterKey($config)->bytesForCrypto(),
            true,
        );
        return SecretKey::fromBase64(base64_encode($derived));
    }

    private function searchAnalyticsKey(ConfigRepository $config): SecretKey
    {
        $derived=hash_hmac(
            'sha256',
            'forwext.analytics.search-term.v1',
            $this->masterKey($config)->bytesForCrypto(),
            true,
        );
        return SecretKey::fromBase64(base64_encode($derived));
    }

    private function sessionStore(ConfigRepository $config, DatabaseConnection $database): SessionStore
    {
        return match ($config->requireString('session.driver')) {
            'file' => new FileSessionStore($this->projectPath($config->requireString('session.path'))),
            'database' => new DatabaseSessionStore($database),
            default => throw new RuntimeException('Configured session driver requires an explicit advanced-runtime composition.'),
        };
    }

    private function localStorage(ConfigRepository $config): LocalStorageDriver
    {
        if ($config->requireString('storage.driver') !== 'local') throw new RuntimeException('Configured storage driver requires an explicit advanced-runtime composition.');
        $baseUrl = $config->get('storage.local.public_base_url');
        if ($baseUrl !== null && !is_string($baseUrl)) throw new RuntimeException('Public storage base URL configuration is invalid.');
        return new LocalStorageDriver(
            $this->projectPath($config->requireString('storage.local.private_root')),
            $this->projectPath($config->requireString('storage.local.public_root')),
            $baseUrl,
        );
    }

    private function marketplaceDeliverySecretProtector(ConfigRepository $config): MarketplaceDeliverySecretProtector
    {
        $master=$this->masterKey($config)->bytesForCrypto();
        $encrypt=hash_hmac('sha256','forwext.marketplace.delivery.encrypt.v1',$master,true);
        $fingerprint=hash_hmac('sha256','forwext.marketplace.delivery.fingerprint.v1',$master,true);
        return new MarketplaceDeliverySecretProtector(
            new SecretCipher(SecretKey::fromBase64(base64_encode($encrypt))),
            SecretKey::fromBase64(base64_encode($fingerprint)),
        );
    }

    private function marketplaceExternalSaleUrlPolicy(ConfigRepository $config): MarketplaceExternalSaleUrlPolicy
    {
        $hosts=$config->get('marketplace.external_sale.allowed_hosts',[]);
        if(!is_array($hosts)||!array_is_list($hosts))throw new RuntimeException('Marketplace external-sale host allowlist must be a list.');
        foreach($hosts as $host)if(!is_string($host))throw new RuntimeException('Marketplace external-sale host allowlist contains an invalid entry.');
        return new MarketplaceExternalSaleUrlPolicy(
            $hosts,
            $config->requireBool('marketplace.external_sale.allow_subdomains'),
            $config->requireString('marketplace.external_sale.utm_source'),
            $config->requireString('marketplace.external_sale.utm_medium'),
        );
    }

    private function externalMusicPolicy(ConfigRepository $config): ProfileMusicExternalPolicy
    {
        $hosts = $config->get('profile_music.external_allowed_hosts', []);
        if (!is_array($hosts) || !array_is_list($hosts)) throw new RuntimeException('Profile music external host allowlist must be a list.');
        foreach ($hosts as $host) if (!is_string($host)) throw new RuntimeException('Profile music external host allowlist contains an invalid entry.');
        return new ProfileMusicExternalPolicy($hosts);
    }

    /** @return list<string> */
    private function profileUrlReservedNames(ConfigRepository $config): array
    {
        $names = $config->get('profile_url.reserved_names', []);
        if (!is_array($names) || !array_is_list($names)) throw new RuntimeException('Reserved custom profile URL names must be a list.');
        foreach ($names as $name) if (!is_string($name)) throw new RuntimeException('Reserved custom profile URL names contain an invalid entry.');
        return $names;
    }

    private function basePath(ConfigRepository $config): BasePath
    {
        $canonicalUrl = RuntimeCanonicalUrlResolver::resolve(
            $config->requireString('routing.canonical_url'),
        );
        $path = parse_url($canonicalUrl, PHP_URL_PATH);
        if ($path === false) throw new RuntimeException('Canonical URL path is invalid.');
        return new BasePath(is_string($path) ? rtrim($path, '/') : '');
    }

    private function paymentProviderRegistry(ConfigRepository $config,SecretStore $secrets):PaymentProviderRegistry
    {
        $providers=[];
        $canonical=$config->get('routing.canonical_url');
        $stripeKey=$secrets->get('payments.stripe.secret_key');
        $stripeWebhook=$secrets->get('payments.stripe.webhook_secret');
        if($config->get('payments.stripe.enabled',false)===true
            &&is_string($canonical)&&is_string($stripeKey)&&$stripeKey!==''
            &&is_string($stripeWebhook)&&$stripeWebhook!==''){
            $providers[]=new StripeCheckoutProvider($stripeKey,$stripeWebhook,$canonical);
        }
        $paypalId=$secrets->get('payments.paypal.client_id');
        $paypalSecret=$secrets->get('payments.paypal.client_secret');
        $paypalWebhook=$secrets->get('payments.paypal.webhook_id');
        if($config->get('payments.paypal.enabled',false)===true
            &&is_string($canonical)&&is_string($paypalId)&&$paypalId!==''
            &&is_string($paypalSecret)&&$paypalSecret!==''&&is_string($paypalWebhook)&&$paypalWebhook!==''){
            $providers[]=new PayPalCheckoutProvider(
                $paypalId,$paypalSecret,$paypalWebhook,$canonical,$config->get('payments.paypal.test_mode',true)===true
            );
        }
        $iyzicoApiKey=$secrets->get('payments.iyzico.api_key');
        $iyzicoSecret=$secrets->get('payments.iyzico.secret_key');
        if($config->get('payments.iyzico.enabled',false)===true
            &&is_string($canonical)&&is_string($iyzicoApiKey)&&$iyzicoApiKey!==''
            &&is_string($iyzicoSecret)&&$iyzicoSecret!==''){
            $providers[]=new IyzicoCheckoutProvider(
                $iyzicoApiKey,$iyzicoSecret,$canonical,$config->get('payments.iyzico.test_mode',true)===true
            );
        }
        $paytrMerchantId=$secrets->get('payments.paytr.merchant_id');
        $paytrMerchantKey=$secrets->get('payments.paytr.merchant_key');
        $paytrMerchantSalt=$secrets->get('payments.paytr.merchant_salt');
        if($config->get('payments.paytr.enabled',false)===true
            &&is_string($canonical)&&is_string($paytrMerchantId)&&$paytrMerchantId!==''
            &&is_string($paytrMerchantKey)&&$paytrMerchantKey!==''
            &&is_string($paytrMerchantSalt)&&$paytrMerchantSalt!==''){
            $providers[]=new PayTrCheckoutProvider(
                $paytrMerchantId,$paytrMerchantKey,$paytrMerchantSalt,$canonical,
                $config->get('payments.paytr.test_mode',true)===true
            );
        }
        return new PaymentProviderRegistry($providers);
    }

    private function projectPath(string $path): string
    {
        if ($path === '' || str_contains($path, "\0")) throw new RuntimeException('Configured project path is invalid.');
        if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/D', $path) === 1) return $path;
        return $this->projectRoot . '/' . ltrim(str_replace('\\', '/', $path), '/');
    }
}
