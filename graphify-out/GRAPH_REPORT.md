# Graph Report - fantasy-phase1  (2026-12-17)

## Corpus Check
- 636 files · ~560,539 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 13 file(s) not represented in the graph (top: (none) 11, .example 1, .plist 1)

## Summary
- 7357 nodes · 20902 edges · 293 communities (132 shown, 161 thin omitted)
- Extraction: 79% EXTRACTED · 21% INFERRED · 0% AMBIGUOUS · INFERRED: 4404 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `0d96dfcb`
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
- .notFound
- messages.php
- .all
- .instance
- SocialMediaStorage
- Js
- SocialController.php
- Ns
- DeterministicRandom
- FriendRepository
- .count
- va
- AbstractCard
- MessageService
- InvalidArgumentException
- NotificationService
- DuelService
- engagement.php
- SocialPeople
- Request
- BattleService
- no
- .fetchAll
- FantasySettings
- TrustCenter
- SocialChallenges
- RankedLeagues
- SafetySettings
- 1. Výchozí stav projektu (analýza)
- SourceRegistry
- TournamentSettings
- App\Core\Database
- TournamentRepository
- SafetyShield
- App\Social\Messages\MessageService
- app.js
- f
- TextNormalizer
- jn
- WatchService
- .time
- CreateContext
- TeamService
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
- SocialService.php
- Application
- App\Repositories\OnlineMatchRepository
- .json
- CardContext
- RadarAdmin
- Database
- safety/run.php
- ContentSnapshot
- .input
- App\Controllers\Api\SafetyController
- e
- LiveMatchPayload
- NewsArticleWriter
- WatchService
- tournaments/run.php
- OpenAiWebSearchProvider
- n
- .present
- FriendDossier
- PlayerXp
- f
- SocialService
- Closure
- .edit
- DataValidator
- renderRegister
- package.json
- .query
- url
- checkout.js
- ui.php
- community.php
- .sendToGroup
- same
- App\Social\SocialPeople
- App\Fantasy\Data\FantasyDataCollector
- RotationEngine
- fantasy/admin.php
- SeasonEngine
- App\Safety\SafetyShield
- .social
- BattleView
- MatchEngine
- SeasonSimulator
- Cs
- SecretStore
- battles.php
- TurnajeOrgProvider
- FantasyController.php
- PdcDatasetValidator
- Submissions
- ranked-ui.php
- 4. Moduly (`app/Career`)
- MessageRepository
- ClubLogos
- intro
- En
- MomentRepository
- App\Safety\Admin\TrustCenter
- TournamentCard
- Router
- UserRepository
- player-games.php
- app-career.php
- public/dashboard.php
- SocialPayload
- helpers.php
- Auth
- ClubLogoAdapter
- .notFound
- MatchStats
- MessageAttachments
- tournaments/admin/_helpers.php
- StrikeService
- career/_helpers.php
- app-nav.php
- PdcDataImporter
- career_db
- Obtížnost kariéry podle úrovně hráče
- RadarJobs
- fantasy/admin/_helpers.php
- phoneUI
- app-statistics.php
- safety/settings.php
- TournamentStages
- TournamentHub
- career.js
- keywords.php
- e2e-api.php
- MatchPayload
- applyHit
- ProDataImporter
- announce-local.sh
- board.js
- social_db
- app
- watch.php
- Rng
- App\Core\Request
- data.php
- CareerException
- SyntheticDataset
- .comment
- TournamentEngine.php
- admin/tournament.php
- Provider
- fantasy/admin/sources.php
- app
- SeasonSimulator.php
- BlockService
- CareerQueries
- CareerMigrator
- Career Difficulty Scaling Implementation Plan
- PlayerProfileFactory
- FakeCommunity
- VerifiedHistoryDataset
- App\Fantasy\Data\MatchContract
- MessageAdapter
- sn
- DartiqoCommunity
- .run
- DuelType
- OnlinePresence
- .react

## God Nodes (most connected - your core abstractions)
1. `Database` - 276 edges
2. `Request` - 240 edges
3. `f()` - 108 edges
4. `MessageService` - 103 edges
5. `uuid()` - 98 edges
6. `OnlineMatchRepository` - 97 edges
7. `fantasy_db()` - 92 edges
8. `MessageRepository` - 87 edges
9. `SocialPeople` - 81 edges
10. `SafetyShield` - 80 edges

## Surprising Connections (you probably didn't know these)
- `5. API` --references--> `CareerEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/CareerEngine.php
- `Workflow` --references--> `DecisionEngine`  [INFERRED]
  docs/SAFETY_SHIELD.md → app/Safety/Decision/DecisionEngine.php
- `Herní kolo` --references--> `GameweekReadiness`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Data/GameweekReadiness.php
- `ADR‑3: Migrace jen pro kariérní DB` --references--> `CareerMigrator`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Support/CareerMigrator.php
- `7. Fáze 1 – Foundation (výsledek)` --references--> `game_open()`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → tests/fantasy/game.php

## Import Cycles
- None detected.

## Communities (293 total, 161 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.03
Nodes (98): addElements(), ai(), an(), ao(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw(), beforeLayout() (+90 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (120): {closure#10}(), {closure#101}(), {closure#103}(), {closure#11}(), {closure#110}(), {closure#111}(), {closure#112}(), {closure#113}() (+112 more)

### Community 3 - ".requireUser"
Cohesion: 0.04
Nodes (11): ApiController, {closure#6}(), {closure#7}(), {closure#9}(), SafetyController, SocialController, SocialGroupsController, SocialMessagesController (+3 more)

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - "fantasy/run.php"
Cohesion: 0.05
Nodes (71): FixtureProvider, {closure#24}(), AssertionFailed, {closure#10}(), {closure#100}(), {closure#102}(), {closure#11}(), {closure#15}() (+63 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.10
Nodes (4): FinanceEngine, {closure#1}(), TournamentEngine, {closure#2}()

### Community 7 - ".notFound"
Cohesion: 0.06
Nodes (6): {closure#3}(), {closure#3}(), DataAdmin, GameAdmin, {closure#103}(), {closure#104}()

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (48): {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#24}(), {closure#25}() (+40 more)

### Community 9 - ".all"
Cohesion: 0.07
Nodes (28): CareerJson, CareerController, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}() (+20 more)

### Community 10 - ".instance"
Cohesion: 0.09
Nodes (18): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#8}(), {closure#9}(), ShieldLogoModeration (+10 more)

### Community 11 - "SocialMediaStorage"
Cohesion: 0.04
Nodes (30): SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, SocialQuotaExceeded, StoryCleaner, StoryRepository, StoryService, {closure#10}() (+22 more)

### Community 12 - "Js"
Cohesion: 0.06
Nodes (8): Ae(), d(), Di(), js(), Js, qs(), Xs(), Y()

### Community 13 - "SocialController.php"
Cohesion: 0.06
Nodes (52): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+44 more)

### Community 14 - "Ns"
Cohesion: 0.06
Nodes (11): As(), Bn(), _calculateBarValuePixels(), initialize(), Ls(), Ns, g(), Rs() (+3 more)

### Community 15 - "DeterministicRandom"
Cohesion: 0.10
Nodes (7): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, 4. Moduly (`app/Career`), {closure#1}()

### Community 16 - "FriendRepository"
Cohesion: 0.10
Nodes (3): FriendController, FriendController, FriendRepository

### Community 17 - ".count"
Cohesion: 0.05
Nodes (6): {closure#10}(), {closure#30}(), SimulationReport, fresh_db(), {closure#1}(), sim_run()

### Community 18 - "va"
Cohesion: 0.06
Nodes (15): _a(), Ci(), Eo, f(), generateLabels(), getCenterPoint(), Hs, ki() (+7 more)

### Community 19 - "AbstractCard"
Cohesion: 0.10
Nodes (3): AbstractCard, MatchResultCard, SystemEventCard

### Community 20 - "MessageService"
Cohesion: 0.07
Nodes (15): {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#6}(), MessageService, {closure#10}() (+7 more)

### Community 22 - "NotificationService"
Cohesion: 0.09
Nodes (5): {closure#1}(), ClubProfiles, Community, NotificationService, NotificationSweep

### Community 23 - "DuelService"
Cohesion: 0.11
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.07
Nodes (21): MessageRules, SocialNotifications, SocialPeople, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}() (+13 more)

### Community 26 - "Request"
Cohesion: 0.06
Nodes (9): DeviceController, LiveMatchController, MatchController, GameController, LiveController, PageController, Request, View (+1 more)

### Community 28 - "no"
Cohesion: 0.03
Nodes (32): a(), aa(), afterDatasetsUpdate(), bo, buildLookupTable(), buildTicks(), ca(), configure() (+24 more)

### Community 29 - ".fetchAll"
Cohesion: 0.03
Nodes (20): GameweekReadiness, {closure#4}(), {closure#7}(), {closure#3}(), {closure#5}(), {closure#6}(), {closure#7}(), PlayerMarket (+12 more)

### Community 30 - "FantasySettings"
Cohesion: 0.08
Nodes (6): {closure#2}(), {closure#6}(), UsageMeter, FantasySettings, SeasonService, Audit

### Community 32 - "SocialChallenges"
Cohesion: 0.07
Nodes (10): ChallengeRecorder, MatchAudit, {closure#1}(), {closure#2}(), {closure#3}(), SocialChallenges, SocialMatchReader, {closure#188}() (+2 more)

### Community 33 - "RankedLeagues"
Cohesion: 0.10
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.06
Nodes (8): {closure#1}(), DecisionEngine, SafetySettings, {closure#1}(), {closure#3}(), Severity, RateLimiter, SpamGuard

### Community 35 - "1. Výchozí stav projektu (analýza)"
Cohesion: 0.17
Nodes (10): 1. Výchozí stav projektu (analýza), 3. Datový model (fáze 1), 5. API, 6. Bezpečnost, 7. Provoz, Dartiqo Career – architektura, Dartiqo, Databáze (+2 more)

### Community 36 - "SourceRegistry"
Cohesion: 0.10
Nodes (7): DataOrchestrator, {closure#1}(), SourceRegistry, DARTIQO FANTASY – test datové proveditelnosti (Data Engine), Doporučení, Výsledky, Zjištění

### Community 37 - "TournamentSettings"
Cohesion: 0.06
Nodes (8): OpenAiClient, ProviderRegistry, ApifyProvider, PosterVisionProvider, ProviderUnavailable, QueryPlanner, UsageMeter, TournamentSettings

### Community 38 - "App\Core\Database"
Cohesion: 0.02
Nodes (25): {closure#6}(), {closure#1}(), {closure#6}(), BudgetExceeded, ProviderUnavailable, {closure#1}(), {closure#2}(), {closure#1}() (+17 more)

### Community 39 - "TournamentRepository"
Cohesion: 0.07
Nodes (9): Distance, Deduplicator, ImportContext, {closure#1}(), ImportPipeline, VerificationEngine, {closure#1}(), Text (+1 more)

### Community 40 - "SafetyShield"
Cohesion: 0.10
Nodes (4): ReportService, SafetyMaintenance, SafetyShield, {closure#29}()

### Community 41 - "App\Social\Messages\MessageService"
Cohesion: 0.06
Nodes (15): {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), GroupService, {closure#1}(), {closure#17}(), {closure#18}() (+7 more)

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - "f"
Cohesion: 0.20
Nodes (42): fantasy_db(), {closure#15}(), {closure#26}(), {closure#33}(), {closure#37}(), {closure#38}(), notes(), {closure#10}() (+34 more)

### Community 44 - "TextNormalizer"
Cohesion: 0.10
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 46 - "WatchService"
Cohesion: 0.11
Nodes (3): WatchMatchCard, WatchProviders, WatchService

### Community 47 - ".time"
Cohesion: 0.09
Nodes (9): {closure#14}(), {closure#28}(), Claims, {closure#1}(), Notifier, Facts, {closure#14}(), {closure#15}() (+1 more)

### Community 48 - "CreateContext"
Cohesion: 0.03
Nodes (18): {closure#31}(), AbstractType, AchievementType, ChallengeType, CreateContext, FindOpponentType, MatchType, MomentType (+10 more)

### Community 49 - "TeamService"
Cohesion: 0.06
Nodes (34): {closure#12}(), Ledger, {closure#6}(), {closure#4}(), {closure#1}(), Clock, Money, {closure#1}() (+26 more)

### Community 50 - "DiscoveryResult"
Cohesion: 0.04
Nodes (16): Cache, DiscoveryResult, Extractor, {closure#1}(), HtmlText, CalendarImportProvider, FacebookDiscoveryProvider, OpenAIWebSearchProvider (+8 more)

### Community 52 - "TournamentController.php"
Cohesion: 0.04
Nodes (32): {closure#10}(), {closure#11}(), {closure#13}(), {closure#15}(), {closure#19}(), {closure#20}(), {closure#21}(), {closure#23}() (+24 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.16
Nodes (3): {closure#37}(), FriendNotifier, PushService

### Community 55 - "engine"
Cohesion: 0.10
Nodes (28): advanceUntilType(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#20}(), {closure#22}(), {closure#23}(), {closure#24}() (+20 more)

### Community 56 - "RankingEngine"
Cohesion: 0.08
Nodes (12): {closure#2}(), {closure#3}(), QualificationEngine, RankingEngine, Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`), Fáze 2 – Playable Career ✅, Fáze 3 – Professional World ✅ (+4 more)

### Community 57 - ".scan"
Cohesion: 0.14
Nodes (4): ExternalTools, ImageInspector, Ocr, VideoInspector

### Community 58 - "tn"
Cohesion: 0.12
Nodes (4): at(), Qs, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (14): be(), ct(), ge(), gs(), ls, ms(), pe(), ps() (+6 more)

### Community 60 - "CareerWorldTest.php"
Cohesion: 0.07
Nodes (13): {closure#14}(), {closure#15}(), {closure#16}(), {closure#18}(), {closure#22}(), {closure#24}(), {closure#25}(), {closure#26}() (+5 more)

### Community 62 - "PlayerStats"
Cohesion: 0.13
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.12
Nodes (12): {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}() (+4 more)

### Community 71 - "RadarAdmin"
Cohesion: 0.09
Nodes (7): {closure#3}(), TournamentAdminController, {closure#4}(), RadarAdmin, {closure#50}(), {closure#51}(), {closure#52}()

### Community 72 - "Database"
Cohesion: 0.09
Nodes (4): DartiqoStatsReader, Database, ApiTokenRepository, FcmTokenRepository

### Community 73 - "safety/run.php"
Cohesion: 0.06
Nodes (28): check(), {closure#2}(), {closure#26}(), {closure#27}(), {closure#28}(), {closure#37}(), {closure#38}(), {closure#39}() (+20 more)

### Community 74 - "ContentSnapshot"
Cohesion: 0.04
Nodes (11): AvatarAdapter, BioAdapter, CommentAdapter, ContentAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter, StoryAdapter (+3 more)

### Community 75 - ".input"
Cohesion: 0.11
Nodes (28): {closure#1}(), {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+20 more)

### Community 76 - "App\Controllers\Api\SafetyController"
Cohesion: 0.06
Nodes (8): {closure#5}(), {closure#1}(), ContentRejectedException, ForbiddenException, RateLimitedException, RestrictedException, SafetyException, ModerationState

### Community 77 - "e"
Cohesion: 0.08
Nodes (24): e(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#1}() (+16 more)

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (5): NewsArticleWriter, {closure#17}(), {closure#1}(), {closure#2}(), {closure#3}()

### Community 80 - "WatchService"
Cohesion: 0.09
Nodes (4): DartiqoLiveProvider, UnconfiguredProProvider, WatchProvider, {closure#1}()

### Community 81 - "tournaments/run.php"
Cohesion: 0.08
Nodes (44): Engagement, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#16}() (+36 more)

### Community 82 - "OpenAiWebSearchProvider"
Cohesion: 0.07
Nodes (24): OpenAiWebSearchProvider, Schemas, 10. Provoz, 12. Herní jádro, ekonomika a bodování (fáze 3–4), 3. ER diagram, 5. API kontrakty, 6. Fáze 0 – Data Feasibility (výsledek), 7. Fáze 1 – Foundation (výsledek) (+16 more)

### Community 83 - "n"
Cohesion: 0.06
Nodes (29): b(), bn, ce(), de, Do(), e(), ei(), g() (+21 more)

### Community 87 - "f"
Cohesion: 0.12
Nodes (19): {closure#34}(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}() (+11 more)

### Community 88 - "SocialService"
Cohesion: 0.04
Nodes (33): {closure#28}(), {closure#9}(), SocialService, {closure#30}(), {closure#31}(), {closure#5}(), {closure#17}(), {closure#20}() (+25 more)

### Community 90 - ".edit"
Cohesion: 0.06
Nodes (18): SocialText, SocialPostTypes, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}() (+10 more)

### Community 91 - "DataValidator"
Cohesion: 0.04
Nodes (26): ConflictResolver, {closure#1}(), {closure#3}(), {closure#6}(), {closure#7}(), {closure#8}(), DataProvider, DataValidator (+18 more)

### Community 92 - "renderRegister"
Cohesion: 0.18
Nodes (18): api(), appPage(), avatarMarkup(), bindAvatar(), load(), bindCommon(), bindTraining(), cropPhoto() (+10 more)

### Community 93 - "package.json"
Cohesion: 0.14
Nodes (15): fs, postcss, tw, devDependencies, postcss@8.5.23, tailwindcss@4.2.1, @tailwindcss/postcss@4.2.1, name (+7 more)

### Community 94 - ".query"
Cohesion: 0.06
Nodes (16): JobQueue, JobRunner, JobScheduler, DataCache, OpenAiResponsesClient, {closure#2}(), {closure#1}(), {closure#10}() (+8 more)

### Community 95 - "url"
Cohesion: 0.21
Nodes (17): authShell(), brand(), cta(), field(), footer(), gameCards(), games(), home() (+9 more)

### Community 96 - "checkout.js"
Cohesion: 0.27
Nodes (16): canFinish(), checkoutableLeaves(), checkoutAlternatives(), checkoutRoute(), checkoutSetup(), computeRoute(), findScoringPath(), insurance() (+8 more)

### Community 97 - "ui.php"
Cohesion: 0.15
Nodes (11): dartiqo_bars(), dartiqo_empty_page(), dartiqo_empty_panel(), dartiqo_i(), dartiqo_icon(), dartiqo_icons(), dartiqo_line(), dartiqo_ring() (+3 more)

### Community 98 - "community.php"
Cohesion: 0.06
Nodes (38): FantasyType, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}() (+30 more)

### Community 100 - "same"
Cohesion: 0.12
Nodes (38): {closure#10}(), {closure#11}(), {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#21}() (+30 more)

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.06
Nodes (3): MessageCards, {closure#1}(), {closure#1}()

### Community 102 - "App\Fantasy\Data\FantasyDataCollector"
Cohesion: 0.13
Nodes (9): {closure#2}(), {closure#3}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}() (+1 more)

### Community 103 - "RotationEngine"
Cohesion: 0.10
Nodes (4): {closure#3}(), GameweekCatalog, ScoringEngine, RotationEngine

### Community 104 - "fantasy/admin.php"
Cohesion: 0.15
Nodes (27): audits(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#16}() (+19 more)

### Community 105 - "SeasonEngine"
Cohesion: 0.08
Nodes (15): CalendarEngine, {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine, 2. Rozhodnutí (ADR), ADR‑1: Oddělená databáze `dartiqo_carreer` (+7 more)

### Community 106 - "App\Safety\SafetyShield"
Cohesion: 0.08
Nodes (9): ModerationProvider, OpenAiModeration, OpenAiTranscriber, ProviderRejected, ProviderUnavailable, Testy, FakeModeration, {closure#1}() (+1 more)

### Community 107 - ".social"
Cohesion: 0.23
Nodes (3): {closure#6}(), {closure#7}(), KeywordRepository

### Community 108 - "BattleView"
Cohesion: 0.13
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 109 - "MatchEngine"
Cohesion: 0.08
Nodes (4): MatchEngine, {closure#1}(), {closure#3}(), OnlineX01

### Community 112 - "SecretStore"
Cohesion: 0.12
Nodes (5): DartConnectApiProvider, SecretStore, {closure#101}(), {closure#96}(), {closure#97}()

### Community 113 - "battles.php"
Cohesion: 0.05
Nodes (14): CheckoutCard, {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#10}(), {closure#14}(), {closure#17}(), {closure#18}() (+6 more)

### Community 114 - "TurnajeOrgProvider"
Cohesion: 0.06
Nodes (3): CsoTerminovkaProvider, ListingProvider, TurnajeOrgProvider

### Community 115 - "FantasyController.php"
Cohesion: 0.09
Nodes (49): {closure#1}(), {closure#10}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}() (+41 more)

### Community 117 - "Submissions"
Cohesion: 0.12
Nodes (5): {closure#22}(), {closure#26}(), Comments, Submissions, RateLimit

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "4. Moduly (`app/Career`)"
Cohesion: 0.20
Nodes (4): CareerDiagnostics, {closure#30}(), {closure#53}(), {closure#62}()

### Community 120 - "MessageRepository"
Cohesion: 0.06
Nodes (6): {closure#2}(), MessageRepository, SocialPush, {closure#62}(), {closure#63}(), {closure#72}()

### Community 121 - "ClubLogos"
Cohesion: 0.17
Nodes (3): ClubLogos, LogoModeration, ManagerLevel

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.13
Nodes (5): MomentController, MomentRepository, FileResponse, MomentPayload, MomentStorage

### Community 126 - "TournamentCard"
Cohesion: 0.13
Nodes (4): TournamentCard, TournamentType, tournaments_db(), TournamentShare

### Community 128 - "UserRepository"
Cohesion: 0.07
Nodes (6): AuthController, PeopleController, AuthController, ProfileController, UserRepository, ProfileService

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 132 - "SocialPayload"
Cohesion: 0.06
Nodes (8): SocialPayload, PollType, ThisOrThatType, {closure#35}(), {closure#39}(), {closure#40}(), {closure#50}(), {closure#54}()

### Community 133 - "helpers.php"
Cohesion: 0.38
Nodes (5): asset(), auth(), bot_photo(), load_env_file(), url()

### Community 136 - ".notFound"
Cohesion: 0.08
Nodes (11): {closure#8}(), {closure#1}(), {closure#2}(), {closure#3}(), ClubService, {closure#1}(), {closure#3}(), {closure#5}() (+3 more)

### Community 139 - "tournaments/admin/_helpers.php"
Cohesion: 0.14
Nodes (12): {closure#1}(), fa_form(), fa_reason(), tr_ago(), tr_btn(), tr_date(), tr_form(), tr_here() (+4 more)

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 143 - "PdcDataImporter"
Cohesion: 0.08
Nodes (8): PdcCatalogAdapter, {closure#1}(), {closure#4}(), PdcDataImporter, 5a. Data a simulační hodnoty, {closure#58}(), {closure#59}(), {closure#60}()

### Community 144 - "career_db"
Cohesion: 0.16
Nodes (24): career_db(), {closure#1}(), {closure#29}(), {closure#37}(), {closure#38}(), {closure#44}(), {closure#55}(), {closure#7}() (+16 more)

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 147 - "fantasy/admin/_helpers.php"
Cohesion: 0.14
Nodes (6): {closure#3}(), fa_badge(), fa_check(), fa_json(), {closure#1}(), {closure#2}()

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 153 - "TournamentHub"
Cohesion: 0.09
Nodes (5): TournamentPublicController, Geocoder, JobRunner, Audit, TournamentHub

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 163 - "ProDataImporter"
Cohesion: 0.13
Nodes (5): {closure#2}(), ProDataImporter, {closure#2}(), {closure#4}(), {closure#2}()

### Community 171 - "social_db"
Cohesion: 0.11
Nodes (16): {closure#10}(), {closure#2}(), {closure#8}(), {closure#9}(), {closure#25}(), {closure#28}(), {closure#7}(), {closure#1}() (+8 more)

### Community 234 - "watch.php"
Cohesion: 0.04
Nodes (5): {closure#20}(), {closure#13}(), {closure#6}(), {closure#7}(), {closure#8}()

### Community 238 - "data.php"
Cohesion: 0.33
Nodes (3): {closure#1}(), {closure#4}(), tr_link()

### Community 239 - "CareerException"
Cohesion: 0.05
Nodes (18): CareerEngine, {closure#1}(), {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}() (+10 more)

### Community 241 - ".comment"
Cohesion: 0.16
Nodes (11): {closure#14}(), {closure#16}(), {closure#3}(), {closure#32}(), uuid(), {closure#106}(), {closure#107}(), {closure#108}() (+3 more)

### Community 242 - "TournamentEngine.php"
Cohesion: 0.06
Nodes (7): {closure#4}(), {closure#1}(), {closure#3}(), {closure#7}(), {closure#8}(), GameDate, {closure#6}()

### Community 259 - "app"
Cohesion: 0.37
Nodes (3): FantasyAdminController, app(), tsc_here()

### Community 262 - "CareerQueries"
Cohesion: 0.08
Nodes (9): CareerPhotos, CareerQueries, {closure#11}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#5}() (+1 more)

### Community 263 - "CareerMigrator"
Cohesion: 0.21
Nodes (7): CareerMigrator, {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#2}(), {closure#3}()

### Community 264 - "Career Difficulty Scaling Implementation Plan"
Cohesion: 0.29
Nodes (6): Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents, Task 3: Show real values and difficulty labels in the app

### Community 266 - "PlayerProfileFactory"
Cohesion: 0.08
Nodes (11): {closure#2}(), CareerCalibration, {closure#1}(), CareerChronicle, CareerRules, CareerWorld, PlayerProfileFactory, SeasonCloser (+3 more)

### Community 284 - "App\Fantasy\Data\MatchContract"
Cohesion: 0.18
Nodes (3): {closure#1}(), MatchContract, Kontrakt dat

### Community 286 - "sn"
Cohesion: 0.33
Nodes (3): nn(), on(), sn

### Community 292 - ".react"
Cohesion: 0.50
Nodes (3): {closure#271}(), {closure#273}(), {closure#276}()

## Knowledge Gaps
- **161 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `UserRepository`, `social/run.php`, `OnlineMatchRepository`, `.requireUser`, `BlockService`, `CareerQueries`, `TournamentEngine`, `CareerMigrator`, `PlayerProfileFactory`, `SocialMediaStorage`, `StrikeService`, `PdcDataImporter`, `FriendRepository`, `.count`, `InvalidArgumentException`, `DuelService`, `engagement.php`, `SocialPeople`, `Request`, `BattleService`, `.fetchAll`, `MessageAdapter`, `TrustCenter`, `DartiqoCommunity`, `RankedLeagues`, `SafetySettings`, `ProDataImporter`, `SocialChallenges`, `1. Výchozí stav projektu (analýza)`, `App\Core\Database`, `SafetyShield`, `PushService`, `RankingEngine`, `PlayerStats`, `Application`, `App\Repositories\OnlineMatchRepository`, `safety/run.php`, `ContentSnapshot`, `App\Controllers\Api\SafetyController`, `NewsArticleWriter`, `FriendDossier`, `PlayerXp`, `Closure`, `.query`, `App\Social\SocialPeople`, `SeasonEngine`, `watch.php`, `App\Safety\SafetyShield`, `DateTimeImmutable`, `MatchEngine`, `CareerException`, `TournamentEngine.php`, `4. Moduly (`app/Career`)`, `MessageRepository`, `MomentRepository`, `App\Safety\Admin\TrustCenter`?**
  _High betweenness centrality (0.199) - this node is a cross-community bridge._
- **Are the 3 inferred relationships involving `Database` (e.g. with `1. Výchozí stav projektu (analýza)` and `1. Analýza existujícího projektu`) actually correct?**
  _`Database` has 3 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.02586206896551724 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `Request` to `UserRepository`, `RankedLeagues`, `Application`, `.requireUser`, `.json`, `.all`, `.instance`, `.input`, `SocialController.php`, `app`, `CareerException`, `FriendRepository`, `PdcDataImporter`, `InvalidArgumentException`, `MomentRepository`, `Router`?**
  _High betweenness centrality (0.038) - this node is a cross-community bridge._
- **Are the 60 inferred relationships involving `f()` (e.g. with `{closure#24}()` and `{closure#9}()`) actually correct?**
  _`f()` has 60 INFERRED edges - model-reasoned connections that need verification._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.02045552677029361 - nodes in this community are weakly interconnected._
- **Why does `Application` connect `Application` to `social/run.php`, `app`, `1. Výchozí stav projektu (analýza)`, `helpers.php`, `Auth`, `App\Core\Database`, `Database`, `SeasonEngine`, `.requireUser`, `SafetyShield`, `same`, `safety/run.php`, `TournamentHub`, `Request`, `MomentRepository`, `Router`?**
  _High betweenness centrality (0.033) - this node is a cross-community bridge._