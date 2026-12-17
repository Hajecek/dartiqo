# Graph Report - fantasy-phase1  (2026-12-17)

## Corpus Check
- 582 files · ~496,319 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 13 file(s) not represented in the graph (top: (none) 11, .example 1, .plist 1)

## Summary
- 6544 nodes · 18175 edges · 281 communities (131 shown, 150 thin omitted)
- Extraction: 80% EXTRACTED · 20% INFERRED · 0% AMBIGUOUS · INFERRED: 3651 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `14d969be`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- chart.umd.min.js
- social/run.php
- OnlineMatchRepository
- .requireUser
- An
- fantasy/run.php
- TournamentEngine
- DataAdmin
- messages.php
- .all
- .instance
- SocialMediaStorage
- Js
- SocialController.php
- Ns
- DeterministicRandom
- FriendRepository
- GroupService
- va
- AbstractCard
- MessageService
- MatchEngine
- safety/run.php
- DuelService
- engagement.php
- SocialPeople
- .json
- BattleService
- no
- SourceRegistry
- FantasySettings
- TrustCenter
- SocialChallenges
- RankedLeagues
- SafetySettings
- SeasonEngine
- n
- ProviderUnavailable
- .input
- TournamentRepository
- SafetyShield
- App\Social\Messages\MessageService
- app.js
- app
- TextNormalizer
- jn
- WatchService
- .time
- .get
- Money
- DiscoveryResult
- TournamentController.php
- Zt
- PushService
- engine
- RankingEngine
- .scan
- tn
- rs
- CareerWorldTest.php
- MatchInsights
- PlayerStats
- DuelCard
- SocialPayload
- SocialService.php
- Application
- App\Repositories\OnlineMatchRepository
- .vote
- CardContext
- RadarAdmin
- PlayerProfileFactory
- Auth
- ContentSnapshot
- Eo
- SafetyException
- e
- TournamentHub
- NewsArticleWriter
- WatchService
- tournaments/run.php
- App\Core\Database
- bn
- .present
- FriendDossier
- PlayerXp
- SocialService
- Closure
- SecretStore
- .insert
- renderRegister
- package.json
- url
- checkout.js
- ui.php
- BlockService
- MessageAttachments
- same
- App\Social\SocialPeople
- .lobbyOpponent
- LiveMatchPayload
- StrikeService
- groups.php
- App\Safety\SafetyShield
- .all
- BattleView
- AvatarAdapter
- b
- Cs
- .orchestrator
- CareerMigrator
- TurnajeOrgProvider
- App\Controllers\Api\FantasyController
- PdcDatasetValidator
- Claims
- ranked-ui.php
- 4. Moduly (`app/Career`)
- MessageRepository
- .query
- intro
- En
- MomentRepository
- App\Safety\Admin\TrustCenter
- MessageInvites
- QuizType
- UserRepository
- player-games.php
- app-career.php
- public/dashboard.php
- .edit
- Finder
- .sendToGroup
- JobScheduler.php
- DataValidator
- MatchStats
- 2. Rozhodnutí (ADR)
- e
- 4. Moduly (`app/Career`)
- career/_helpers.php
- app-nav.php
- PdcDataImporter
- MatchRepository.php
- Obtížnost kariéry podle úrovně hráče
- .time
- fantasy/admin/_helpers.php
- phoneUI
- app-statistics.php
- safety/settings.php
- MomentPayload
- SocialRepository
- career.js
- keywords.php
- e2e-api.php
- OpenAiResponsesClient
- applyHit
- career_db
- announce-local.sh
- board.js
- SocialNotifications
- OnlinePresence
- watch.php
- MatchContract.php
- FantasyController
- data.php
- CareerException
- InvalidArgumentException
- PresentContext
- TournamentEngine.php
- admin/tournament.php
- .fetchAll
- fantasy/admin/sources.php
- .react
- TournamentCard
- ProDataImporter
- SocialOpponents
- App\Controllers\Api\SafetyController
- 1. Výchozí stav projektu (analýza)
- AchievementType
- Career Difficulty Scaling Implementation Plan
- SocialPostType
- ChallengeType
- PostType
- MomentType
- FindOpponentType
- ThisOrThatType

## God Nodes (most connected - your core abstractions)
1. `Database` - 280 edges
2. `Request` - 240 edges
3. `MessageService` - 103 edges
4. `uuid()` - 98 edges
5. `OnlineMatchRepository` - 97 edges
6. `MessageRepository` - 87 edges
7. `SocialPeople` - 81 edges
8. `SafetyShield` - 79 edges
9. `SocialService` - 78 edges
10. `engine()` - 76 edges

## Surprising Connections (you probably didn't know these)
- `ADR-F10: Server rozhoduje, klient zobrazuje` --references--> `Clock`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Support/Clock.php
- `ADR‑3: Migrace jen pro kariérní DB` --references--> `CareerMigrator`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Support/CareerMigrator.php
- `5. API` --references--> `CareerEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/CareerEngine.php
- `Workflow` --references--> `DecisionEngine`  [INFERRED]
  docs/SAFETY_SHIELD.md → app/Safety/Decision/DecisionEngine.php
- `4. Doménové služby` --references--> `DataAdmin`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Admin/DataAdmin.php

## Import Cycles
- None detected.

## Communities (281 total, 150 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.03
Nodes (89): {closure#10}(), {closure#103}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#11}(), {closure#110}(), {closure#111}() (+81 more)

### Community 2 - "OnlineMatchRepository"
Cohesion: 0.09
Nodes (3): OnlineMatchRepository, {closure#1}(), {closure#2}()

### Community 3 - ".requireUser"
Cohesion: 0.05
Nodes (5): SocialController, SocialGroupsController, SocialMessagesController, SocialWatchController, TournamentController

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - "fantasy/run.php"
Cohesion: 0.06
Nodes (76): FixtureProvider, fantasy_db(), AssertionFailed, {closure#1}(), {closure#10}(), {closure#100}(), {closure#102}(), {closure#11}() (+68 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.08
Nodes (4): {closure#1}(), TournamentEngine, TournamentStages, {closure#2}()

### Community 7 - "DataAdmin"
Cohesion: 0.08
Nodes (6): {closure#3}(), FantasyAdminController, {closure#3}(), DataAdmin, {closure#103}(), {closure#104}()

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (52): {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#24}(), {closure#25}(), {closure#29}() (+44 more)

### Community 9 - ".all"
Cohesion: 0.17
Nodes (26): CareerJson, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}() (+18 more)

### Community 10 - ".instance"
Cohesion: 0.09
Nodes (22): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+14 more)

### Community 11 - "SocialMediaStorage"
Cohesion: 0.05
Nodes (24): SocialMediaStorage, SocialPhotoStorage, SocialQuotaExceeded, StoryCleaner, StoryRepository, StoryService, CreateContext, {closure#11}() (+16 more)

### Community 12 - "Js"
Cohesion: 0.07
Nodes (4): Ae(), d(), Js, Xs()

### Community 13 - "SocialController.php"
Cohesion: 0.06
Nodes (53): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+45 more)

### Community 14 - "Ns"
Cohesion: 0.07
Nodes (10): As(), Bn(), _calculateBarValuePixels(), Ls(), Ns, g(), Rs(), rt() (+2 more)

### Community 15 - "DeterministicRandom"
Cohesion: 0.10
Nodes (6): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, {closure#1}()

### Community 16 - "FriendRepository"
Cohesion: 0.09
Nodes (4): FriendController, FriendController, View, FriendRepository

### Community 17 - "GroupService"
Cohesion: 0.14
Nodes (3): {closure#1}(), {closure#5}(), GroupService

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - "AbstractCard"
Cohesion: 0.09
Nodes (4): AbstractCard, CheckoutCard, MatchResultCard, SystemEventCard

### Community 20 - "MessageService"
Cohesion: 0.08
Nodes (10): {closure#10}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), MessageService, {closure#10}() (+2 more)

### Community 21 - "MatchEngine"
Cohesion: 0.08
Nodes (11): MatchEngine, OnlineX01, 1. Výchozí stav projektu (analýza), Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`), Fáze 2 – Playable Career ✅, Fáze 3 – Professional World ✅, Fáze 4 – Career Immersion ✅ (+3 more)

### Community 22 - "safety/run.php"
Cohesion: 0.06
Nodes (24): SettingsEditor, check(), {closure#1}(), {closure#26}(), {closure#36}(), {closure#37}(), {closure#38}(), {closure#39}() (+16 more)

### Community 23 - "DuelService"
Cohesion: 0.11
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.11
Nodes (18): SocialPeople, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}(), {closure#240}(), {closure#241}() (+10 more)

### Community 26 - ".json"
Cohesion: 0.06
Nodes (10): ApiController, DeviceController, LiveMatchController, MatchController, OnlineMatchController, RankedController, GameController, LiveController (+2 more)

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - "SourceRegistry"
Cohesion: 0.12
Nodes (3): DataOrchestrator, {closure#1}(), SourceRegistry

### Community 30 - "FantasySettings"
Cohesion: 0.09
Nodes (5): BudgetExceeded, GameweekReadiness, ProviderUnavailable, UsageMeter, FantasySettings

### Community 32 - "SocialChallenges"
Cohesion: 0.09
Nodes (11): {closure#1}(), ChallengeRecorder, MatchAudit, {closure#2}(), {closure#3}(), SocialChallenges, SocialMatchReader, record_challenge_match() (+3 more)

### Community 33 - "RankedLeagues"
Cohesion: 0.12
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.07
Nodes (6): {closure#1}(), DecisionEngine, SafetySettings, {closure#3}(), Severity, SpamGuard

### Community 35 - "SeasonEngine"
Cohesion: 0.06
Nodes (21): CalendarEngine, {closure#4}(), {closure#1}(), {closure#3}(), {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}() (+13 more)

### Community 36 - "n"
Cohesion: 0.10
Nodes (19): a(), aa(), afterDatasetsUpdate(), Di(), Do(), g(), _i(), ko (+11 more)

### Community 37 - "ProviderUnavailable"
Cohesion: 0.04
Nodes (12): BudgetExceeded, OpenAiClient, ApifyProvider, PosterVisionProvider, SearchProvider, SerpAPIProvider, ProviderUnavailable, QueryPlanner (+4 more)

### Community 38 - ".input"
Cohesion: 0.09
Nodes (38): {closure#1}(), {closure#2}(), {closure#8}(), {closure#9}(), {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}() (+30 more)

### Community 39 - "TournamentRepository"
Cohesion: 0.07
Nodes (9): Distance, Deduplicator, ImportContext, {closure#1}(), ImportPipeline, VerificationEngine, {closure#1}(), Text (+1 more)

### Community 40 - "SafetyShield"
Cohesion: 0.08
Nodes (9): AccountActions, ReportService, SafetyMaintenance, {closure#1}(), SafetyShield, RateLimiter, {closure#27}(), {closure#28}() (+1 more)

### Community 41 - "App\Social\Messages\MessageService"
Cohesion: 0.08
Nodes (13): {closure#4}(), {closure#6}(), {closure#1}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}(), {closure#3}() (+5 more)

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - "app"
Cohesion: 0.12
Nodes (8): CareerController, SafetyAdminController, app(), asset(), auth(), bot_photo(), load_env_file(), url()

### Community 44 - "TextNormalizer"
Cohesion: 0.10
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 47 - ".time"
Cohesion: 0.08
Nodes (8): {closure#14}(), {closure#22}(), {closure#1}(), Comments, Notifier, Submissions, Facts, {closure#2}()

### Community 48 - ".get"
Cohesion: 0.07
Nodes (7): AbstractType, DuelType, MatchType, PhotoType, TextType, {closure#5}(), {closure#48}()

### Community 49 - "Money"
Cohesion: 0.13
Nodes (5): CategoryEngine, {closure#2}(), Money, ADR-F4: Peníze jako celé libry v `BIGINT`, {closure#6}()

### Community 50 - "DiscoveryResult"
Cohesion: 0.04
Nodes (14): Cache, DiscoveryResult, Extractor, HtmlText, ProviderRegistry, CalendarImportProvider, FacebookDiscoveryProvider, ManualImportProvider (+6 more)

### Community 52 - "TournamentController.php"
Cohesion: 0.06
Nodes (29): {closure#10}(), {closure#11}(), {closure#13}(), {closure#15}(), {closure#19}(), {closure#20}(), {closure#21}(), {closure#23}() (+21 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.11
Nodes (4): {closure#37}(), FcmTokenRepository, FriendNotifier, PushService

### Community 55 - "engine"
Cohesion: 0.11
Nodes (25): {closure#12}(), {closure#22}(), {closure#23}(), {closure#24}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#32}() (+17 more)

### Community 56 - "RankingEngine"
Cohesion: 0.09
Nodes (4): {closure#2}(), {closure#3}(), QualificationEngine, RankingEngine

### Community 57 - ".scan"
Cohesion: 0.14
Nodes (4): ExternalTools, ImageInspector, Ocr, VideoInspector

### Community 58 - "tn"
Cohesion: 0.11
Nodes (6): at(), nn(), on(), sn, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (12): ct(), ge(), gs(), ls, ms(), ps(), rs, _s() (+4 more)

### Community 60 - "CareerWorldTest.php"
Cohesion: 0.07
Nodes (18): {closure#13}(), {closure#14}(), {closure#16}(), {closure#18}(), {closure#19}(), {closure#22}(), {closure#23}(), {closure#24}() (+10 more)

### Community 62 - "PlayerStats"
Cohesion: 0.12
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 65 - "SocialService.php"
Cohesion: 0.07
Nodes (3): {closure#4}(), {closure#5}(), {closure#9}()

### Community 66 - "Application"
Cohesion: 0.06
Nodes (4): Application, Router, ADR‑1: Oddělená databáze `dartiqo_carreer`, ADR-F1: Oddělená DB `dartiqo_fantasy`

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.14
Nodes (13): Database, {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}() (+5 more)

### Community 69 - ".vote"
Cohesion: 0.09
Nodes (18): {closure#10}(), {closure#101}(), {closure#275}(), {closure#28}(), {closure#29}(), {closure#30}(), {closure#31}(), {closure#32}() (+10 more)

### Community 71 - "RadarAdmin"
Cohesion: 0.09
Nodes (7): {closure#3}(), TournamentAdminController, {closure#4}(), RadarAdmin, {closure#50}(), {closure#51}(), {closure#52}()

### Community 72 - "PlayerProfileFactory"
Cohesion: 0.14
Nodes (6): {closure#2}(), CareerCalibration, {closure#1}(), PlayerProfileFactory, WorldSeeder, {closure#5}()

### Community 74 - "ContentSnapshot"
Cohesion: 0.03
Nodes (12): BioAdapter, CommentAdapter, ContentAdapter, MessageAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter, ReporterScoped (+4 more)

### Community 75 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 76 - "SafetyException"
Cohesion: 0.12
Nodes (5): ContentRejectedException, ForbiddenException, RateLimitedException, RestrictedException, SafetyException

### Community 77 - "e"
Cohesion: 0.11
Nodes (12): {closure#1}(), tsc_chart(), tsc_detail(), tsc_here(), tsc_outcome(), tsc_pager(), tsc_severity(), tsc_stat() (+4 more)

### Community 78 - "TournamentHub"
Cohesion: 0.08
Nodes (5): TournamentPublicController, Geocoder, JobRunner, Audit, TournamentHub

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (3): NewsArticleWriter, {closure#2}(), {closure#3}()

### Community 80 - "WatchService"
Cohesion: 0.07
Nodes (5): DartiqoLiveProvider, UnconfiguredProProvider, WatchProvider, WatchProviders, {closure#1}()

### Community 81 - "tournaments/run.php"
Cohesion: 0.08
Nodes (43): Engagement, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#16}() (+35 more)

### Community 82 - "App\Core\Database"
Cohesion: 0.05
Nodes (22): JobQueue, JobScheduler, FantasyDataCollector, ImportJournal, MatchContract, {closure#2}(), {closure#3}(), RankingImporter (+14 more)

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 88 - "SocialService"
Cohesion: 0.07
Nodes (13): {closure#28}(), SocialService, {closure#14}(), {closure#16}(), {closure#3}(), {closure#32}(), uuid(), {closure#186}() (+5 more)

### Community 90 - "SecretStore"
Cohesion: 0.11
Nodes (5): DartConnectApiProvider, SecretStore, {closure#101}(), {closure#96}(), {closure#97}()

### Community 91 - ".insert"
Cohesion: 0.07
Nodes (10): {closure#1}(), {closure#3}(), {closure#6}(), {closure#7}(), {closure#8}(), DataProvider, {closure#1}(), {closure#3}() (+2 more)

### Community 92 - "renderRegister"
Cohesion: 0.18
Nodes (18): api(), appPage(), avatarMarkup(), bindAvatar(), load(), bindCommon(), bindTraining(), cropPhoto() (+10 more)

### Community 93 - "package.json"
Cohesion: 0.14
Nodes (15): fs, postcss, tw, devDependencies, postcss@8.5.23, tailwindcss@4.2.1, @tailwindcss/postcss@4.2.1, name (+7 more)

### Community 95 - "url"
Cohesion: 0.21
Nodes (17): authShell(), brand(), cta(), field(), footer(), gameCards(), games(), home() (+9 more)

### Community 96 - "checkout.js"
Cohesion: 0.27
Nodes (16): canFinish(), checkoutableLeaves(), checkoutAlternatives(), checkoutRoute(), checkoutSetup(), computeRoute(), findScoringPath(), insurance() (+8 more)

### Community 97 - "ui.php"
Cohesion: 0.15
Nodes (11): dartiqo_bars(), dartiqo_empty_page(), dartiqo_empty_panel(), dartiqo_i(), dartiqo_icon(), dartiqo_icons(), dartiqo_line(), dartiqo_ring() (+3 more)

### Community 100 - "same"
Cohesion: 0.12
Nodes (38): {closure#1}(), {closure#10}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}() (+30 more)

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.08
Nodes (3): MessageCards, {closure#1}(), {closure#1}()

### Community 102 - ".lobbyOpponent"
Cohesion: 0.05
Nodes (41): {closure#30}(), {closure#31}(), {closure#5}(), {closure#157}(), {closure#158}(), {closure#159}(), {closure#161}(), {closure#162}() (+33 more)

### Community 105 - "groups.php"
Cohesion: 0.03
Nodes (12): {closure#10}(), {closure#14}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}() (+4 more)

### Community 106 - "App\Safety\SafetyShield"
Cohesion: 0.09
Nodes (7): ModerationProvider, OpenAiModeration, ProviderRejected, ProviderUnavailable, Testy, FakeModeration, {closure#13}()

### Community 107 - ".all"
Cohesion: 0.08
Nodes (3): CareerController, PageController, Request

### Community 108 - "BattleView"
Cohesion: 0.14
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 109 - "AvatarAdapter"
Cohesion: 0.12
Nodes (3): AvatarAdapter, Quarantine, AvatarStorage

### Community 110 - "b"
Cohesion: 0.17
Nodes (6): b(), ce(), de, he(), Qs, te()

### Community 112 - ".orchestrator"
Cohesion: 0.17
Nodes (8): ScopedProvider, {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}()

### Community 113 - "CareerMigrator"
Cohesion: 0.20
Nodes (4): CareerMigrator, {closure#2}(), {closure#3}(), {closure#5}()

### Community 114 - "TurnajeOrgProvider"
Cohesion: 0.06
Nodes (3): CsoTerminovkaProvider, ListingProvider, TurnajeOrgProvider

### Community 115 - "App\Controllers\Api\FantasyController"
Cohesion: 0.07
Nodes (21): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#2}(), {closure#3}(), {closure#4}() (+13 more)

### Community 117 - "Claims"
Cohesion: 0.23
Nodes (5): {closure#28}(), Claims, {closure#14}(), {closure#15}(), {closure#17}()

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "4. Moduly (`app/Career`)"
Cohesion: 0.20
Nodes (4): CareerDiagnostics, {closure#30}(), {closure#53}(), {closure#62}()

### Community 120 - "MessageRepository"
Cohesion: 0.05
Nodes (8): {closure#2}(), MessageRepository, MessageRules, SocialPush, {closure#15}(), {closure#45}(), {closure#59}(), {closure#63}()

### Community 121 - ".query"
Cohesion: 0.09
Nodes (14): JobRunner, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#4}(), {closure#7}() (+6 more)

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.15
Nodes (4): MomentController, MomentRepository, FileResponse, MomentStorage

### Community 125 - "App\Safety\Admin\TrustCenter"
Cohesion: 0.06
Nodes (4): {closure#5}(), {closure#4}(), {closure#1}(), ModerationState

### Community 128 - "UserRepository"
Cohesion: 0.07
Nodes (6): AuthController, PeopleController, AuthController, ProfileController, UserRepository, ProfileService

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 132 - ".edit"
Cohesion: 0.07
Nodes (19): SocialText, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}(), {closure#208}() (+11 more)

### Community 134 - ".sendToGroup"
Cohesion: 0.21
Nodes (3): MessageCard, {closure#11}(), {closure#20}()

### Community 136 - "DataValidator"
Cohesion: 0.09
Nodes (6): DataValidator, PlayerMatcher, DARTIQO FANTASY – test datové proveditelnosti (Data Engine), Doporučení, Výsledky, Zjištění

### Community 138 - "2. Rozhodnutí (ADR)"
Cohesion: 0.06
Nodes (27): ConflictResolver, 10. Provoz, 11. Datové zdroje a automatický engine (fáze 2), 2. Rozhodnutí (ADR), 3. ER diagram, 5. API kontrakty, 6. Fáze 0 – Data Feasibility (výsledek), 7. Fáze 1 – Foundation (výsledek) (+19 more)

### Community 139 - "e"
Cohesion: 0.09
Nodes (22): e(), fa_form(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), {closure#1}(), {closure#2}() (+14 more)

### Community 140 - "4. Moduly (`app/Career`)"
Cohesion: 0.09
Nodes (11): CareerChronicle, CareerRules, CareerWorld, FinanceEngine, SeasonCloser, WorldGenerator, 3. Datový model (fáze 1), 4. Moduly (`app/Career`) (+3 more)

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 143 - "PdcDataImporter"
Cohesion: 0.08
Nodes (8): PdcCatalogAdapter, {closure#1}(), {closure#4}(), PdcDataImporter, 5a. Data a simulační hodnoty, {closure#58}(), {closure#59}(), {closure#60}()

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 146 - ".time"
Cohesion: 0.14
Nodes (4): {closure#1}(), RadarJobs, SafeHttp, {closure#30}()

### Community 147 - "fantasy/admin/_helpers.php"
Cohesion: 0.22
Nodes (4): fa_badge(), fa_check(), {closure#1}(), {closure#2}()

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 150 - "safety/settings.php"
Cohesion: 0.25
Nodes (4): tsc_csrf(), {closure#1}(), {closure#2}(), {closure#4}()

### Community 153 - "SocialRepository"
Cohesion: 0.04
Nodes (15): SocialRepository, {closure#12}(), {closure#35}(), {closure#18}(), {closure#19}(), {closure#20}(), {closure#209}(), {closure#42}() (+7 more)

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 161 - "OpenAiResponsesClient"
Cohesion: 0.09
Nodes (5): DataCache, OpenAiResponsesClient, OpenAiWebSearchProvider, Schemas, ADR-F9: GPT jen sbírá data, nikdy nerozhoduje

### Community 163 - "career_db"
Cohesion: 0.16
Nodes (24): career_db(), advanceUntilType(), {closure#28}(), {closure#29}(), {closure#38}(), {closure#44}(), {closure#55}(), {closure#7}() (+16 more)

### Community 234 - "watch.php"
Cohesion: 0.11
Nodes (6): {closure#4}(), {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#14}()

### Community 239 - "CareerException"
Cohesion: 0.05
Nodes (20): CareerEngine, {closure#1}(), {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}() (+12 more)

### Community 257 - ".fetchAll"
Cohesion: 0.06
Nodes (11): CareerPhotos, CareerQueries, {closure#11}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#5}() (+3 more)

### Community 259 - ".react"
Cohesion: 0.50
Nodes (3): {closure#271}(), {closure#273}(), {closure#276}()

### Community 260 - "TournamentCard"
Cohesion: 0.12
Nodes (5): TournamentCard, TournamentType, tournaments_db(), TournamentShare, {closure#47}()

### Community 262 - "SocialOpponents"
Cohesion: 0.08
Nodes (10): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), SocialOpponents, {closure#33}(), {closure#40}() (+2 more)

### Community 264 - "App\Controllers\Api\SafetyController"
Cohesion: 0.15
Nodes (4): {closure#6}(), {closure#7}(), {closure#9}(), SafetyController

### Community 265 - "1. Výchozí stav projektu (analýza)"
Cohesion: 0.33
Nodes (4): Dartiqo, Databáze, Kariéra (Dartiqo Career), Social

### Community 269 - "Career Difficulty Scaling Implementation Plan"
Cohesion: 0.29
Nodes (6): Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents, Task 3: Show real values and difficulty labels in the app

## Knowledge Gaps
- **150 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `App\Repositories\OnlineMatchRepository` to `UserRepository`, `.fetchAll`, `OnlineMatchRepository`, `social/run.php`, `TournamentEngine`, `SocialOpponents`, `App\Controllers\Api\SafetyController`, `OpenAiModeration.php`, `.instance`, `App\Social\Stories\StoryRepository`, `4. Moduly (`app/Career`)`, `SocialController.php`, `SocialMediaStorage`, `PdcDataImporter`, `FriendRepository`, `MatchRepository.php`, `MatchEngine`, `safety/run.php`, `DuelService`, `engagement.php`, `SocialPeople`, `.json`, `BattleService`, `SocialRepository`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `SeasonEngine`, `SafetyShield`, `SocialNotifications`, `PushService`, `RankingEngine`, `PlayerStats`, `Application`, `PlayerProfileFactory`, `ContentSnapshot`, `SafetyException`, `NewsArticleWriter`, `WatchService`, `App\Core\Database`, `FriendDossier`, `PlayerXp`, `MomentRepository.php`, `Closure`, `.insert`, `FriendDossier.php`, `BlockService`, `App\Social\SocialPeople`, `StrikeService`, `groups.php`, `App\Safety\SafetyShield`, `AvatarAdapter`, `CareerException`, `InvalidArgumentException`, `CareerMigrator`, `TournamentEngine.php`, `4. Moduly (`app/Career`)`, `.query`, `MomentRepository`, `App\Safety\Admin\TrustCenter`, `MessageInvites`?**
  _High betweenness centrality (0.224) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `Database` (e.g. with `1. Výchozí stav projektu (analýza)` and `1. Analýza existujícího projektu`) actually correct?**
  _`Database` has 2 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `.all` to `UserRepository`, `Application`, `.requireUser`, `.input`, `.all`, `.instance`, `app`, `SocialController.php`, `CareerException`, `FriendRepository`, `tournaments/run.php`, `.json`, `MomentRepository`?**
  _High betweenness centrality (0.043) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `MessageService` (e.g. with `{closure#24}()` and `record_challenge_match()`) actually correct?**
  _`MessageService` has 2 INFERRED edges - model-reasoned connections that need verification._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.025477707006369428 - nodes in this community are weakly interconnected._
- **Why does `SocialPeople` connect `SocialPeople` to `social/run.php`, `OnlineMatchRepository`, `.edit`, `App\Controllers\Api\SafetyController`, `SocialMediaStorage`, `SocialController.php`, `DuelService`, `SocialRepository`, `BattleService`, `SocialChallenges`, `.input`, `SocialNotifications`, `App\Repositories\OnlineMatchRepository`, `.vote`, `WatchService`, `tournaments/run.php`, `SocialService`, `Closure`, `BlockService`, `App\Social\SocialPeople`, `MessageRepository`?**
  _High betweenness centrality (0.032) - this node is a cross-community bridge._