# Graph Report - fantasy-tour-players  (2026-12-19)

## Corpus Check
- 694 files · ~696,088 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 13 file(s) not represented in the graph (top: (none) 11, .example 1, .plist 1)

## Summary
- 8095 nodes · 23108 edges · 330 communities (147 shown, 183 thin omitted)
- Extraction: 78% EXTRACTED · 22% INFERRED · 0% AMBIGUOUS · INFERRED: 5083 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `b0de5852`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- chart.umd.min.js
- social/run.php
- Database
- .requireUser
- An
- fantasy/run.php
- TournamentEngine
- GameAdmin
- messages.php
- .all
- .comment
- SocialMediaStorage
- Js
- SocialController.php
- Ns
- DeterministicRandom
- FriendRepository
- .count
- va
- DataValidator
- MessageService
- FantasySettings
- .nowSql
- DuelService
- engagement.php
- SocialPeople
- SafetyShield
- BattleService
- no
- .lobbyOpponent
- SocialPayload
- TrustCenter
- SocialChallenges
- RankedLeagues
- SafetySettings
- CareerDiagnostics
- tactical.php
- TournamentSettings
- InvalidArgumentException
- TournamentRepository
- .run
- MessageRepository
- app.js
- f
- TextNormalizer
- jn
- WatchService
- ClubService
- CreateContext
- TeamService
- DiscoveryResult
- TournamentController.php
- Zt
- PushService
- JobRunner
- social_db
- SourceRegistry
- tn
- rs
- MatchRepository
- MatchInsights
- PlayerStats
- PageController
- StrikeService
- SocialService.php
- Application
- n
- App\Repositories\OnlineMatchRepository
- App\Controllers\Api\SafetyController
- CardContext
- RadarAdmin
- .transaction
- .count
- ContentSnapshot
- .input
- .instance
- e
- LiveMatchPayload
- NewsArticleWriter
- DartiqoLiveProvider
- tournaments/run.php
- 4. Doménové služby
- bn
- BattleCard
- FriendDossier
- PlayerXp
- TournamentEngine.php
- SocialService
- Closure
- .edit
- DuelCard
- renderRegister
- package.json
- .query
- url
- checkout.js
- ui.php
- community.php
- Submissions
- engine
- App\Social\SocialPeople
- App\Core\Database
- SeasonSimulator
- fantasy/admin.php
- Auth
- App\Safety\SafetyShield
- App\Fantasy\Season\CategoryEngine
- App\Fantasy\Tactical\TacticalMarket
- .time
- SyntheticDataset
- Cs
- DartsApiProvider
- battles.php
- TurnajeOrgProvider
- FantasyController.php
- PdcDatasetValidator
- AbstractCard
- ranked-ui.php
- Eo
- MessageRepository
- CareerWorldTest.php
- intro
- En
- MomentStorage
- WikipediaParser
- SeasonCalendarImporter
- App\Fantasy\Support\FantasyException
- UserRepository
- player-games.php
- app-career.php
- public/dashboard.php
- DataAdmin
- TournamentCard
- PriceEngine
- LeagueService
- MatchRepository
- MessageAttachments
- tournaments/admin/_helpers.php
- ClubLogos
- career/_helpers.php
- app-nav.php
- PdcDataImporter
- InvalidArgumentException
- Obtížnost kariéry podle úrovně hráče
- RadarJobs
- ShareCards
- phoneUI
- app-statistics.php
- safety/settings.php
- CsoTerminovkaProvider
- App\Safety\Admin\TrustCenter
- career.js
- keywords.php
- e2e-api.php
- b
- applyHit
- ProDataImporter
- announce-local.sh
- board.js
- SafetyAdminController
- OnlineMatchRepository
- groups.php
- MissionEngine.php
- ok
- App\Core\Request
- data.php
- CareerException
- MatchEngine
- SeasonEngine
- admin/tournament.php
- AvatarAdapter
- fantasy/admin/sources.php
- app
- security.php
- .sendToGroup
- CareerQueries.php
- TacticalAdmin
- same
- 1. Výchozí stav projektu (analýza)
- ClubLogoAdapter
- .scanVideo
- Scout.php
- .fetchAll
- Notifier
- fantasy/admin/_helpers.php
- DartScoresFileProvider
- DartScoresPage
- .present
- DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost
- .canMessage
- Provider
- .run
- MessageAdapter
- App\Fantasy\Fantasy
- FakeCommunity
- DartiqoCommunity
- App\Controllers\Api\SocialWatchController
- Router
- PremierLeagueFantasy
- App\Fantasy\Scoring\ScoringEngine
- 13. Pokročilé funkce (fáze 9)
- helpers.php
- OnlinePresence
- PlayerProfileFactory
- ApiTokenRepository
- MomentRepository
- MomentPayload
- DuelType
- WatchMatchCard
- WatchProviders
- matrix.php
- .notFound
- .show
- RuntimeException
- WatchProvider
- UnconfiguredProProvider
- SyntheticDataset.php
- .isSelectable

## God Nodes (most connected - your core abstractions)
1. `Database` - 276 edges
2. `Request` - 240 edges
3. `fantasy_db()` - 141 edges
4. `f()` - 139 edges
5. `same()` - 106 edges
6. `MessageService` - 103 edges
7. `uuid()` - 98 edges
8. `OnlineMatchRepository` - 97 edges
9. `FantasyController` - 88 edges
10. `MessageRepository` - 87 edges

## Surprising Connections (you probably didn't know these)
- `ADR‑3: Migrace jen pro kariérní DB` --references--> `CareerMigrator`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Support/CareerMigrator.php
- `ADR‑6: Referenční data PDC vs. herní svět` --references--> `SeasonEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/SeasonEngine.php
- `Workflow` --references--> `DecisionEngine`  [INFERRED]
  docs/SAFETY_SHIELD.md → app/Safety/Decision/DecisionEngine.php
- `4. Doménové služby` --references--> `FantasyDataCollector`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Data/FantasyDataCollector.php
- `6. Fáze 0 – Data Feasibility (výsledek)` --references--> `FantasyDataCollector`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Data/FantasyDataCollector.php

## Import Cycles
- None detected.

## Communities (330 total, 183 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (102): {closure#10}(), {closure#101}(), {closure#103}(), {closure#11}(), {closure#110}(), {closure#111}(), {closure#112}(), {closure#113}() (+94 more)

### Community 2 - "Database"
Cohesion: 0.06
Nodes (11): CareerCalibration, CareerChronicle, CareerRules, CareerWorld, DartiqoStatsReader, SaveGameEngine, WorldGenerator, CareerAccess (+3 more)

### Community 3 - ".requireUser"
Cohesion: 0.05
Nodes (5): MomentController, SocialController, TournamentController, Request, FileResponse

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - "fantasy/run.php"
Cohesion: 0.05
Nodes (78): FixtureProvider, {closure#28}(), {closure#35}(), {closure#2}(), AssertionFailed, {closure#10}(), {closure#100}(), {closure#101}() (+70 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.07
Nodes (11): {closure#2}(), {closure#1}(), FinanceEngine, {closure#1}(), {closure#1}(), TournamentEngine, TournamentStages, {closure#1}() (+3 more)

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (50): {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#24}(), {closure#25}(), {closure#29}() (+42 more)

### Community 9 - ".all"
Cohesion: 0.07
Nodes (28): CareerJson, CareerController, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}() (+20 more)

### Community 10 - ".comment"
Cohesion: 0.12
Nodes (14): {closure#14}(), {closure#16}(), {closure#17}(), {closure#3}(), {closure#32}(), uuid(), {closure#106}(), {closure#107}() (+6 more)

### Community 11 - "SocialMediaStorage"
Cohesion: 0.04
Nodes (30): SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, SocialQuotaExceeded, StoryCleaner, StoryRepository, StoryService, {closure#11}() (+22 more)

### Community 12 - "Js"
Cohesion: 0.07
Nodes (4): Ae(), d(), Js, Xs()

### Community 13 - "SocialController.php"
Cohesion: 0.08
Nodes (52): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+44 more)

### Community 14 - "Ns"
Cohesion: 0.07
Nodes (10): As(), Bn(), _calculateBarValuePixels(), Ls(), Ns, g(), Rs(), rt() (+2 more)

### Community 15 - "DeterministicRandom"
Cohesion: 0.09
Nodes (8): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, 4. Moduly (`app/Career`), {closure#1}(), {closure#3}()

### Community 16 - "FriendRepository"
Cohesion: 0.08
Nodes (5): FriendController, FriendController, TournamentPublicController, View, FriendRepository

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - "DataValidator"
Cohesion: 0.05
Nodes (16): {closure#1}(), {closure#3}(), {closure#6}(), {closure#7}(), {closure#8}(), DataProvider, DataValidator, {closure#1}() (+8 more)

### Community 20 - "MessageService"
Cohesion: 0.09
Nodes (5): MessageService, {closure#10}(), {closure#19}(), {closure#48}(), {closure#63}()

### Community 21 - "FantasySettings"
Cohesion: 0.06
Nodes (8): {closure#1}(), Community, NotificationService, {closure#1}(), {closure#6}(), NotificationSweep, UsageMeter, FantasySettings

### Community 22 - ".nowSql"
Cohesion: 0.07
Nodes (20): {closure#1}(), {closure#2}(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#8}(), GameweekReadiness, PastSeasonImporter (+12 more)

### Community 23 - "DuelService"
Cohesion: 0.11
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.04
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.09
Nodes (20): SocialNotifications, SocialPeople, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}(), {closure#240}() (+12 more)

### Community 26 - "SafetyShield"
Cohesion: 0.07
Nodes (5): ContentAdapter, AccountActions, {closure#1}(), SafetyShield, {closure#1}()

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - ".lobbyOpponent"
Cohesion: 0.18
Nodes (10): {closure#224}(), {closure#225}(), {closure#226}(), {closure#227}(), {closure#228}(), {closure#229}(), {closure#230}(), {closure#231}() (+2 more)

### Community 30 - "SocialPayload"
Cohesion: 0.07
Nodes (5): SocialPayload, PollType, ThisOrThatType, {closure#49}(), {closure#50}()

### Community 31 - "TrustCenter"
Cohesion: 0.12
Nodes (4): TrustCenter, {closure#27}(), {closure#28}(), {closure#36}()

### Community 32 - "SocialChallenges"
Cohesion: 0.09
Nodes (7): ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, {closure#188}(), {closure#189}(), {closure#190}()

### Community 33 - "RankedLeagues"
Cohesion: 0.10
Nodes (4): RankedController, {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.07
Nodes (6): {closure#1}(), DecisionEngine, ImageInspector, SafetySettings, Severity, SpamGuard

### Community 35 - "CareerDiagnostics"
Cohesion: 0.22
Nodes (3): CareerDiagnostics, {closure#30}(), {closure#62}()

### Community 36 - "tactical.php"
Cohesion: 0.05
Nodes (23): {closure#1}(), LineupOptimizer, TacticalAdvisor, 14. Tactical Five, {closure#10}(), {closure#12}(), {closure#13}(), {closure#20}() (+15 more)

### Community 37 - "TournamentSettings"
Cohesion: 0.06
Nodes (9): Cache, Extractor, OpenAiClient, ProviderRegistry, OpenAIWebSearchProvider, PosterVisionProvider, Regions, UsageMeter (+1 more)

### Community 38 - "InvalidArgumentException"
Cohesion: 0.07
Nodes (3): OnlineX01, {closure#2}(), MessageInvites

### Community 39 - "TournamentRepository"
Cohesion: 0.08
Nodes (8): Deduplicator, ImportContext, {closure#1}(), ImportPipeline, VerificationEngine, {closure#1}(), Text, TournamentRepository

### Community 41 - "MessageRepository"
Cohesion: 0.06
Nodes (16): {closure#1}(), {closure#2}(), {closure#4}(), {closure#5}(), {closure#6}(), GroupService, {closure#1}(), {closure#17}() (+8 more)

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - "f"
Cohesion: 0.15
Nodes (67): fantasy_db(), {closure#15}(), adv_missions(), adv_trophies(), adv_xp(), {closure#1}(), {closure#12}(), {closure#14}() (+59 more)

### Community 44 - "TextNormalizer"
Cohesion: 0.10
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 47 - "ClubService"
Cohesion: 0.05
Nodes (8): {closure#3}(), ClubService, ManagerLevel, {closure#1}(), ManagerXp, Divisions, TrophyEngine, XpLedger

### Community 48 - "CreateContext"
Cohesion: 0.03
Nodes (17): AbstractType, AchievementType, ChallengeType, CreateContext, FindOpponentType, MatchType, MomentType, PhotoType (+9 more)

### Community 49 - "TeamService"
Cohesion: 0.07
Nodes (15): Ledger, {closure#3}(), {closure#1}(), PlayerPhoto, Money, {closure#11}(), TacticalMarket, {closure#3}() (+7 more)

### Community 50 - "DiscoveryResult"
Cohesion: 0.05
Nodes (14): DiscoveryResult, {closure#1}(), HtmlText, CalendarImportProvider, FacebookDiscoveryProvider, RSSImportProvider, SearchProvider, SerpAPIProvider (+6 more)

### Community 52 - "TournamentController.php"
Cohesion: 0.07
Nodes (29): {closure#10}(), {closure#11}(), {closure#13}(), {closure#15}(), {closure#19}(), {closure#20}(), {closure#21}(), {closure#22}() (+21 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.11
Nodes (4): {closure#37}(), FcmTokenRepository, FriendNotifier, PushService

### Community 56 - "social_db"
Cohesion: 0.15
Nodes (17): {closure#10}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+9 more)

### Community 57 - "SourceRegistry"
Cohesion: 0.09
Nodes (8): DataOrchestrator, ScopedProvider, {closure#1}(), SourceRegistry, DARTIQO FANTASY – test datové proveditelnosti (Data Engine), Doporučení, Výsledky, Zjištění

### Community 58 - "tn"
Cohesion: 0.11
Nodes (6): at(), nn(), on(), sn, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (12): ct(), ge(), gs(), ls, ms(), ps(), rs, _s() (+4 more)

### Community 60 - "MatchRepository"
Cohesion: 0.10
Nodes (6): OnlineMatchController, {closure#5}(), {closure#6}(), {closure#7}(), {closure#9}(), SafetyController

### Community 62 - "PlayerStats"
Cohesion: 0.13
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 64 - "StrikeService"
Cohesion: 0.17
Nodes (3): AuditLog, {closure#1}(), StrikeService

### Community 66 - "Application"
Cohesion: 0.06
Nodes (3): Application, ADR‑1: Oddělená databáze `dartiqo_carreer`, ADR-F1: Oddělená DB `dartiqo_fantasy`

### Community 67 - "n"
Cohesion: 0.10
Nodes (19): a(), aa(), afterDatasetsUpdate(), Di(), Do(), g(), _i(), ko (+11 more)

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.21
Nodes (10): {closure#10}(), {closure#11}(), {closure#12}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+2 more)

### Community 69 - "App\Controllers\Api\SafetyController"
Cohesion: 0.12
Nodes (5): ContentRejectedException, ForbiddenException, RateLimitedException, RestrictedException, SafetyException

### Community 71 - "RadarAdmin"
Cohesion: 0.08
Nodes (7): {closure#3}(), TournamentAdminController, {closure#4}(), RadarAdmin, {closure#50}(), {closure#51}(), {closure#52}()

### Community 72 - ".transaction"
Cohesion: 0.07
Nodes (10): CategoryEngine, {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), SocialOpponents, {closure#34}() (+2 more)

### Community 73 - ".count"
Cohesion: 0.07
Nodes (15): SimulationReport, {closure#2}(), {closure#5}(), {closure#8}(), {closure#9}(), TacticalReport, MatchHistory, {closure#5}() (+7 more)

### Community 74 - "ContentSnapshot"
Cohesion: 0.05
Nodes (8): BioAdapter, CommentAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter, ContentSnapshot, ModerationState, Co se kontroluje

### Community 75 - ".input"
Cohesion: 0.09
Nodes (27): {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}() (+19 more)

### Community 76 - ".instance"
Cohesion: 0.04
Nodes (46): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+38 more)

### Community 77 - "e"
Cohesion: 0.07
Nodes (26): e(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), {closure#1}() (+18 more)

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (4): NewsArticleWriter, {closure#1}(), {closure#2}(), {closure#3}()

### Community 81 - "tournaments/run.php"
Cohesion: 0.10
Nodes (43): Engagement, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#16}() (+35 more)

### Community 82 - "4. Doménové služby"
Cohesion: 0.04
Nodes (39): ConflictResolver, DataCache, {closure#1}(), MatchContract, OpenAiResponsesClient, OpenAiWebSearchProvider, Schemas, 10. Provoz (+31 more)

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 84 - "BattleCard"
Cohesion: 0.13
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 88 - "SocialService"
Cohesion: 0.04
Nodes (36): {closure#2}(), {closure#28}(), SocialService, {closure#10}(), {closure#35}(), {closure#157}(), {closure#158}(), {closure#159}() (+28 more)

### Community 90 - ".edit"
Cohesion: 0.06
Nodes (18): SocialText, SocialPostTypes, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}() (+10 more)

### Community 92 - "renderRegister"
Cohesion: 0.18
Nodes (18): api(), appPage(), avatarMarkup(), bindAvatar(), load(), bindCommon(), bindTraining(), cropPhoto() (+10 more)

### Community 93 - "package.json"
Cohesion: 0.14
Nodes (15): fs, postcss, tw, devDependencies, postcss@8.5.23, tailwindcss@4.2.1, @tailwindcss/postcss@4.2.1, name (+7 more)

### Community 94 - ".query"
Cohesion: 0.04
Nodes (23): JobRunner, {closure#6}(), JobScheduler, {closure#1}(), MissionEngine, BlockService, {closure#1}(), {closure#2}() (+15 more)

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
Cohesion: 0.04
Nodes (59): FantasyType, {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}(), {closure#20}() (+51 more)

### Community 100 - "engine"
Cohesion: 0.08
Nodes (29): CareerMigrator, {closure#12}(), {closure#2}(), {closure#22}(), {closure#23}(), {closure#24}(), {closure#25}(), {closure#26}() (+21 more)

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.08
Nodes (3): MessageCards, {closure#1}(), {closure#1}()

### Community 102 - "App\Core\Database"
Cohesion: 0.04
Nodes (18): PlayerMerger, PositionPricing, {closure#2}(), RewardEngine, SeasonService, SimulationDatabase, Audit, IdempotencyStore (+10 more)

### Community 103 - "SeasonSimulator"
Cohesion: 0.12
Nodes (3): ManagerStrategy, {closure#15}(), SeasonSimulator

### Community 104 - "fantasy/admin.php"
Cohesion: 0.15
Nodes (28): audits(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#16}() (+20 more)

### Community 106 - "App\Safety\SafetyShield"
Cohesion: 0.11
Nodes (6): ModerationProvider, OpenAiModeration, ProviderUnavailable, Testy, FakeModeration, {closure#13}()

### Community 107 - "App\Fantasy\Season\CategoryEngine"
Cohesion: 0.13
Nodes (3): VerifiedHistoryDataset, {closure#2}(), {closure#4}()

### Community 109 - ".time"
Cohesion: 0.06
Nodes (14): {closure#14}(), {closure#3}(), {closure#5}(), {closure#1}(), Finder, Preferences, Distance, Facts (+6 more)

### Community 112 - "DartsApiProvider"
Cohesion: 0.05
Nodes (8): DartConnectApiProvider, DartsApiProvider, ProviderUnavailable, {closure#2}(), {closure#3}(), ResultsFileProvider, SecretStore, {closure#108}()

### Community 113 - "battles.php"
Cohesion: 0.05
Nodes (11): {closure#4}(), CheckoutCard, {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#13}(), {closure#14}() (+3 more)

### Community 115 - "FantasyController.php"
Cohesion: 0.07
Nodes (64): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}() (+56 more)

### Community 117 - "AbstractCard"
Cohesion: 0.10
Nodes (3): AbstractCard, MatchResultCard, SystemEventCard

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 120 - "MessageRepository"
Cohesion: 0.06
Nodes (7): MessageRepository, {closure#7}(), SocialPush, {closure#15}(), {closure#59}(), {closure#62}(), {closure#72}()

### Community 121 - "CareerWorldTest.php"
Cohesion: 0.07
Nodes (11): {closure#14}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#22}(), {closure#23}(), {closure#24}(), {closure#25}() (+3 more)

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 125 - "WikipediaParser"
Cohesion: 0.08
Nodes (4): WikipediaParser, {closure#4}(), {closure#5}(), {closure#6}()

### Community 126 - "SeasonCalendarImporter"
Cohesion: 0.17
Nodes (5): JobQueue, {closure#1}(), {closure#2}(), SeasonCalendarImporter, Herní kola z kalendáře

### Community 127 - "App\Fantasy\Support\FantasyException"
Cohesion: 0.03
Nodes (14): {closure#2}(), {closure#1}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#1}(), {closure#9}(), Clock (+6 more)

### Community 128 - "UserRepository"
Cohesion: 0.07
Nodes (6): AuthController, PeopleController, AuthController, ProfileController, UserRepository, ProfileService

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 133 - "DataAdmin"
Cohesion: 0.10
Nodes (5): {closure#3}(), {closure#3}(), DataAdmin, {closure#110}(), {closure#111}()

### Community 134 - "TournamentCard"
Cohesion: 0.13
Nodes (4): TournamentCard, TournamentType, TournamentShare, {closure#47}()

### Community 135 - "PriceEngine"
Cohesion: 0.23
Nodes (3): {closure#1}(), PriceEngine, Odměny, ceny, žebříčky

### Community 136 - "LeagueService"
Cohesion: 0.08
Nodes (7): HeadToHead, LeagueService, {closure#13}(), {closure#2}(), {closure#4}(), LeaderboardService, FantasyException

### Community 137 - "MatchRepository"
Cohesion: 0.05
Nodes (10): ApiController, DeviceController, LiveMatchController, MatchController, GameController, LiveController, MatchRepository, MatchStats (+2 more)

### Community 139 - "tournaments/admin/_helpers.php"
Cohesion: 0.14
Nodes (12): {closure#1}(), fa_form(), fa_reason(), tr_ago(), tr_btn(), tr_date(), tr_form(), tr_here() (+4 more)

### Community 140 - "ClubLogos"
Cohesion: 0.18
Nodes (3): ClubLogos, LogoModeration, ShieldLogoModeration

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 143 - "PdcDataImporter"
Cohesion: 0.09
Nodes (8): PdcCatalogAdapter, {closure#1}(), {closure#4}(), PdcDataImporter, 5a. Data a simulační hodnoty, {closure#58}(), {closure#59}(), {closure#60}()

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 153 - "App\Safety\Admin\TrustCenter"
Cohesion: 0.07
Nodes (3): StoryAdapter, {closure#4}(), Quarantine

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 161 - "b"
Cohesion: 0.17
Nodes (6): b(), ce(), de, he(), Qs, te()

### Community 173 - "OnlineMatchRepository"
Cohesion: 0.11
Nodes (3): {closure#2}(), {closure#3}(), OnlineMatchRepository

### Community 234 - "groups.php"
Cohesion: 0.04
Nodes (8): {closure#10}(), {closure#14}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}()

### Community 236 - "ok"
Cohesion: 0.31
Nodes (12): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+4 more)

### Community 237 - "App\Core\Request"
Cohesion: 0.09
Nodes (3): FantasyController, {closure#1}(), SocialGroupsController

### Community 238 - "data.php"
Cohesion: 0.33
Nodes (3): {closure#1}(), {closure#4}(), tr_link()

### Community 239 - "CareerException"
Cohesion: 0.05
Nodes (27): CareerEngine, {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}() (+19 more)

### Community 240 - "MatchEngine"
Cohesion: 0.12
Nodes (10): MatchEngine, Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`), Fáze 1 – Foundation ✅ (tato větev), Fáze 2 – Playable Career ✅, Fáze 3 – Professional World ✅, Fáze 4 – Career Immersion ✅, Fáze 5 – Production Readiness (+2 more)

### Community 242 - "SeasonEngine"
Cohesion: 0.04
Nodes (19): {closure#1}(), {closure#4}(), CareerStateReader, {closure#1}(), {closure#3}(), {closure#2}(), {closure#3}(), QualificationEngine (+11 more)

### Community 257 - "AvatarAdapter"
Cohesion: 0.13
Nodes (3): AvatarAdapter, SafetyMaintenance, AvatarStorage

### Community 259 - "app"
Cohesion: 0.34
Nodes (3): FantasyAdminController, app(), tsc_here()

### Community 260 - "security.php"
Cohesion: 0.13
Nodes (5): {closure#10}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#6}()

### Community 261 - ".sendToGroup"
Cohesion: 0.18
Nodes (3): MessageCard, {closure#11}(), {closure#20}()

### Community 262 - "CareerQueries.php"
Cohesion: 0.13
Nodes (4): {closure#11}(), {closure#5}(), {closure#6}(), {closure#8}()

### Community 263 - "TacticalAdmin"
Cohesion: 0.10
Nodes (11): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#6}(), TacticalAdmin, ScoringEngine, PositionScoring (+3 more)

### Community 264 - "same"
Cohesion: 0.08
Nodes (69): career_db(), advanceUntilType(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}() (+61 more)

### Community 266 - "1. Výchozí stav projektu (analýza)"
Cohesion: 0.33
Nodes (4): Dartiqo, Databáze, Kariéra (Dartiqo Career), Social

### Community 270 - ".scanVideo"
Cohesion: 0.25
Nodes (3): ExternalTools, Ocr, VideoInspector

### Community 285 - ".fetchAll"
Cohesion: 0.05
Nodes (10): CareerPhotos, CareerQueries, {closure#7}(), {closure#5}(), {closure#3}(), GameweekCatalog, PlayerMarket, Scout (+2 more)

### Community 287 - "fantasy/admin/_helpers.php"
Cohesion: 0.14
Nodes (6): {closure#3}(), fa_badge(), fa_check(), fa_json(), {closure#1}(), {closure#2}()

### Community 289 - "DartScoresFileProvider"
Cohesion: 0.16
Nodes (3): {closure#2}(), DartScoresFileProvider, {closure#31}()

### Community 290 - "DartScoresPage"
Cohesion: 0.17
Nodes (3): DartScoresPage, 7. Fáze 1 – Foundation (výsledek), {closure#3}()

### Community 292 - "DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost"
Cohesion: 0.07
Nodes (24): 1. Ověřená historie – BLOKUJE, 2. Výsledky syntetického modelu (3 semínka × 30 kol × 72 manažerů), 3. Návrhy změn pravidel (k rozhodnutí, NEJSOU zapnuté), 3a. Cenový index v2 (zapnuto), 4. Varianta: kapitál £88M + Major ×1,25 + rotace 4/10 (index v1, 3 semínka), 5. Zátěžový test (2 000 klubů, 3 kola, 8 souběžných procesů), 6. Bezpečnost (bod 29 zadání), 7. Tactical Five (syntetický model, 128 hráčů, 24 kol, 52 manažerů) (+16 more)

### Community 298 - "App\Fantasy\Fantasy"
Cohesion: 0.03
Nodes (19): BudgetExceeded, {closure#2}(), {closure#4}(), {closure#7}(), {closure#8}(), {closure#9}(), Fantasy, {closure#2}() (+11 more)

### Community 301 - "App\Controllers\Api\SocialWatchController"
Cohesion: 0.33
Nodes (4): {closure#1}(), {closure#2}(), {closure#3}(), SocialWatchController

### Community 304 - "App\Fantasy\Scoring\ScoringEngine"
Cohesion: 0.07
Nodes (3): {closure#50}(), {closure#7}(), Positions

### Community 305 - "13. Pokročilé funkce (fáze 9)"
Cohesion: 0.25
Nodes (8): 13. Pokročilé funkce (fáze 9), Divize (`Community/Divisions`), Head-to-Head (`Community/HeadToHead`), Manager XP a trofeje (`Club/ManagerXp`, `Progression/XpLedger`, `Progression/TrophyEngine`), Mise kola (`Progression/MissionEngine`), Premier League Fantasy (`Special/PremierLeagueFantasy`), Scout (`Pro/Scout`), Testy

### Community 306 - "helpers.php"
Cohesion: 0.38
Nodes (5): asset(), auth(), bot_photo(), load_env_file(), url()

### Community 308 - "PlayerProfileFactory"
Cohesion: 0.14
Nodes (10): PlayerProfileFactory, WorldSeeder, Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents, Task 3: Show real values and difficulty labels in the app (+2 more)

### Community 319 - ".notFound"
Cohesion: 0.10
Nodes (11): {closure#13}(), {closure#14}(), {closure#15}(), {closure#66}(), {closure#68}(), {closure#69}(), {closure#74}(), {closure#4}() (+3 more)

### Community 320 - ".show"
Cohesion: 0.22
Nodes (8): {closure#30}(), {closure#31}(), {closure#5}(), {closure#17}(), {closure#41}(), {closure#43}(), {closure#45}(), {closure#46}()

## Knowledge Gaps
- **183 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `UserRepository`, `AvatarAdapter`, `social/run.php`, `TournamentEngine`, `CareerQueries.php`, `MatchRepository`, `SocialMediaStorage`, `PdcDataImporter`, `FriendRepository`, `DuelService`, `engagement.php`, `App\Safety\Admin\TrustCenter`, `SafetyShield`, `BattleService`, `SocialPeople`, `.fetchAll`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `CareerDiagnostics`, `InvalidArgumentException`, `MessageAdapter`, `DartiqoCommunity`, `OnlineMatchRepository`, `TeamService`, `PlayerProfileFactory`, `ApiTokenRepository`, `PushService`, `TournamentController.php`, `MomentRepository`, `PlayerStats`, `StrikeService`, `Application`, `App\Repositories\OnlineMatchRepository`, `CardContext`, `.transaction`, `MomentRepository.php`, `ContentSnapshot`, `.count`, `.instance`, `NewsArticleWriter`, `FriendDossier`, `PlayerXp`, `TournamentEngine.php`, `Closure`, `.query`, `engine`, `App\Social\SocialPeople`, `App\Core\Database`, `groups.php`, `App\Safety\SafetyShield`, `App\Fantasy\Season\CategoryEngine`, `CareerException`, `MatchEngine`, `SeasonEngine`, `App\Fantasy\Support\FantasyException`?**
  _High betweenness centrality (0.185) - this node is a cross-community bridge._
- **Are the 3 inferred relationships involving `Database` (e.g. with `1. Výchozí stav projektu (analýza)` and `1. Analýza existujícího projektu`) actually correct?**
  _`Database` has 3 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `fantasy_db()` connect `f` to `community.php`, `app`, `Application`, `fantasy/run.php`, `App\Core\Database`, `tactical.php`, `fantasy/admin.php`, `.count`, `TacticalAdmin`, `App\Fantasy\Season\CategoryEngine`, `ok`, `ClubLogoAdapter`, `App\Fantasy\Scoring\ScoringEngine`, `helpers.php`, `FantasyController.php`?**
  _High betweenness centrality (0.031) - this node is a cross-community bridge._
- **Are the 138 inferred relationships involving `fantasy_db()` (e.g. with `{closure#50}()` and `{closure#51}()`) actually correct?**
  _`fantasy_db()` has 138 INFERRED edges - model-reasoned connections that need verification._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.02292282430213465 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `.requireUser` to `UserRepository`, `.all`, `MatchRepository`, `SocialController.php`, `PdcDataImporter`, `FriendRepository`, `RankedLeagues`, `InvalidArgumentException`, `SafetyAdminController`, `Router`, `TournamentController.php`, `ApiTokenRepository`, `PushService`, `MatchRepository`, `PageController`, `Application`, `.input`, `.instance`, `LiveMatchPayload`, `App\Core\Request`, `CareerException`, `MomentStorage`?**
  _High betweenness centrality (0.030) - this node is a cross-community bridge._