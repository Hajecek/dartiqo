# Graph Report - dartiqo  (2026-12-19)

## Corpus Check
- 703 files · ~715,137 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 15 file(s) not represented in the graph (top: (none) 13, .example 1, .plist 1)

## Summary
- 8203 nodes · 23446 edges · 316 communities (147 shown, 169 thin omitted)
- Extraction: 78% EXTRACTED · 22% INFERRED · 0% AMBIGUOUS · INFERRED: 5186 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `3127e71d`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- chart.umd.min.js
- social/run.php
- Database
- App\Controllers\Api\SocialWatchController
- An
- fantasy/run.php
- TournamentEngine
- .invalid
- messages.php
- .all
- SeasonEngine
- SocialMediaStorage
- Js
- SocialController.php
- Ns
- DeterministicRandom
- Fantasy.php
- .count
- va
- .insert
- MessageService
- FantasySettings
- Request
- DuelService
- engagement.php
- SocialPeople
- SafetyShield
- BattleService
- no
- .json
- SocialPayload
- TrustCenter
- SocialChallenges
- RankedLeagues
- SafetySettings
- safety/run.php
- tactical.php
- TournamentSettings
- InvalidArgumentException
- TournamentRepository
- SocialMediaStorage
- App\Social\Messages\MessageService
- app.js
- f
- groups.php
- jn
- WatchService
- .notFound
- CreateContext
- TeamService
- DiscoveryResult
- .input
- Zt
- PushService
- NewsArticleWriter
- GroupService
- SourceRegistry
- tn
- rs
- PageController
- MatchInsights
- PlayerStats
- OpenAiWebSearchProvider
- StrikeService
- SocialService.php
- Application
- n
- App\Repositories\OnlineMatchRepository
- .insert
- CardContext
- RadarAdmin
- .transaction
- .count
- ContentSnapshot
- .conflict
- App\Fantasy\Tactical\PlayerIntelligence
- e
- LiveMatchPayload
- advanced.php
- DartiqoLiveProvider
- tournaments/run.php
- UserRepository
- bn
- BattleCard
- FriendDossier
- PlayerXp
- DataAdmin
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
- MessageRepository
- DataProvider
- App\Social\SocialPeople
- App\Core\Database
- SeasonSimulator
- fantasy/admin.php
- Auth
- App\Safety\SafetyShield
- App\Fantasy\Season\CategoryEngine
- App\Fantasy\Tactical\TacticalMarket
- Claims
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
- CareerDiagnostics
- SeasonSimulator.php
- intro
- En
- RuntimeException
- WikipediaParser
- TournamentCard
- DartScoresSync
- FriendRepository
- player-games.php
- app-career.php
- public/dashboard.php
- App\Fantasy\Progression\MissionEngine
- TournamentHub
- PriceEngine
- .nowSql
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
- App\Safety\Admin\TrustCenter
- phoneUI
- app-statistics.php
- safety/settings.php
- Finder
- App\Safety\Admin\TrustCenter
- career.js
- keywords.php
- e2e-api.php
- b
- applyHit
- fantasy/schedule.php
- announce-local.sh
- board.js
- Dartiqo Career – roadmapa
- OnlineMatchRepository
- .sendToGroup
- App\Fantasy\Progression\TrophyEngine
- ok
- App\Core\Request
- data.php
- CareerException
- MatchEngine
- BlockService
- .fetch
- admin/tournament.php
- AvatarStorage
- fantasy/admin/sources.php
- app
- security.php
- .register
- CareerQueries.php
- App\Fantasy\Scoring\ScoringEngine
- same
- 2. Rozhodnutí (ADR)
- .scanVideo
- DartScoresEvent
- .fetchAll
- Notifier
- fantasy/admin/_helpers.php
- .isSelectable
- DartScoresFileProvider
- DartScoresPage
- .present
- DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost
- TACTICAL FIVE – podklady, stav a výsledky
- CareerMigrator
- Scout.php
- .run
- Fantasy
- FakeCommunity
- DartiqoCommunity
- .update
- Router
- App\Fantasy\Community\ClubProfiles
- fantasy-fetch-dartscores.php
- 13. Pokročilé funkce (fáze 9)
- OnlinePresence
- _fields.php
- PlayerProfileFactory
- DARTIQO FANTASY – architektura
- matrix.php
- .show
- SyntheticDataset.php

## God Nodes (most connected - your core abstractions)
1. `Database` - 276 edges
2. `Request` - 240 edges
3. `f()` - 146 edges
4. `fantasy_db()` - 146 edges
5. `same()` - 112 edges
6. `MessageService` - 103 edges
7. `uuid()` - 98 edges
8. `OnlineMatchRepository` - 97 edges
9. `FantasyController` - 88 edges
10. `MessageRepository` - 87 edges

## Surprising Connections (you probably didn't know these)
- `ADR-F10: Server rozhoduje, klient zobrazuje` --references--> `Clock`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Support/Clock.php
- `ADR‑6: Referenční data PDC vs. herní svět` --references--> `SeasonEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/SeasonEngine.php
- `5. API` --references--> `CareerEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/CareerEngine.php
- `ADR‑7: Normalizace oproti návrhu v zadání` --references--> `CalendarEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/CalendarEngine.php
- `ADR‑3: Migrace jen pro kariérní DB` --references--> `CareerMigrator`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Support/CareerMigrator.php

## Import Cycles
- None detected.

## Communities (316 total, 169 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (119): {closure#10}(), {closure#101}(), {closure#103}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#11}(), {closure#110}() (+111 more)

### Community 2 - "Database"
Cohesion: 0.06
Nodes (12): CareerCalibration, CareerChronicle, CareerRules, CareerWorld, DartiqoStatsReader, SaveGameEngine, WorldGenerator, CareerAccess (+4 more)

### Community 3 - "App\Controllers\Api\SocialWatchController"
Cohesion: 0.33
Nodes (4): {closure#1}(), {closure#2}(), {closure#3}(), SocialWatchController

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - "fantasy/run.php"
Cohesion: 0.05
Nodes (89): FixtureProvider, fantasy_db(), {closure#28}(), {closure#39}(), {closure#2}(), AssertionFailed, {closure#10}(), {closure#100}() (+81 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.05
Nodes (9): {closure#1}(), FinanceEngine, {closure#2}(), QualificationEngine, RankingEngine, {closure#1}(), SeasonCloser, TournamentEngine (+1 more)

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (51): ContentRejectedException, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#24}(), {closure#25}() (+43 more)

### Community 9 - ".all"
Cohesion: 0.07
Nodes (30): CareerJson, CareerViews, CareerController, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}() (+22 more)

### Community 10 - "SeasonEngine"
Cohesion: 0.15
Nodes (7): {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine, {closure#57}(), {closure#61}()

### Community 11 - "SocialMediaStorage"
Cohesion: 0.06
Nodes (26): StoryRepository, StoryService, {closure#14}(), {closure#16}(), {closure#17}(), {closure#3}(), {closure#32}(), uuid() (+18 more)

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
Cohesion: 0.10
Nodes (7): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, {closure#1}(), {closure#3}()

### Community 16 - "Fantasy.php"
Cohesion: 0.04
Nodes (12): {closure#3}(), ClubService, GameweekReadiness, {closure#1}(), {closure#4}(), {closure#9}(), GameweekEngine, RewardEngine (+4 more)

### Community 17 - ".count"
Cohesion: 0.05
Nodes (3): {closure#10}(), {closure#30}(), SimulationReport

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - ".insert"
Cohesion: 0.05
Nodes (15): DataValidator, {closure#3}(), {closure#6}(), FantasyDataCollector, ImportJournal, RankingImporter, ScopedProvider, {closure#1}() (+7 more)

### Community 20 - "MessageService"
Cohesion: 0.07
Nodes (11): {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), MessageService, {closure#10}(), {closure#19}() (+3 more)

### Community 21 - "FantasySettings"
Cohesion: 0.07
Nodes (5): Community, NotificationService, {closure#1}(), UsageMeter, FantasySettings

### Community 22 - "Request"
Cohesion: 0.06
Nodes (3): SocialController, TournamentController, Request

### Community 23 - "DuelService"
Cohesion: 0.10
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.09
Nodes (19): SocialNotifications, SocialPeople, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}(), {closure#240}() (+11 more)

### Community 26 - "SafetyShield"
Cohesion: 0.08
Nodes (6): ContentAdapter, OpenAiTranscriber, {closure#1}(), {closure#3}(), SafetyShield, {closure#1}()

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - ".json"
Cohesion: 0.08
Nodes (11): ApiController, AuthController, DeviceController, LiveMatchController, OnlineMatchController, RankedController, {closure#6}(), {closure#7}() (+3 more)

### Community 30 - "SocialPayload"
Cohesion: 0.07
Nodes (6): SocialPayload, PollType, ThisOrThatType, {closure#35}(), {closure#50}(), {closure#54}()

### Community 32 - "SocialChallenges"
Cohesion: 0.09
Nodes (9): {closure#1}(), ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, record_challenge_match(), {closure#188}(), {closure#189}() (+1 more)

### Community 33 - "RankedLeagues"
Cohesion: 0.10
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.06
Nodes (8): {closure#1}(), DecisionEngine, SafetySettings, Severity, SpamGuard, ProfanityFilter, TextNormalizer, Workflow

### Community 35 - "safety/run.php"
Cohesion: 0.04
Nodes (52): {closure#1}(), {closure#5}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}() (+44 more)

### Community 36 - "tactical.php"
Cohesion: 0.05
Nodes (21): {closure#1}(), LineupOptimizer, TacticalAdvisor, {closure#10}(), {closure#12}(), {closure#13}(), {closure#15}(), {closure#20}() (+13 more)

### Community 37 - "TournamentSettings"
Cohesion: 0.04
Nodes (13): Cache, Extractor, OpenAiClient, ProviderRegistry, FacebookDiscoveryProvider, ManualImportProvider, OpenAIWebSearchProvider, PosterVisionProvider (+5 more)

### Community 39 - "TournamentRepository"
Cohesion: 0.07
Nodes (9): Distance, Deduplicator, ImportContext, {closure#1}(), ImportPipeline, VerificationEngine, {closure#1}(), Text (+1 more)

### Community 40 - "SocialMediaStorage"
Cohesion: 0.06
Nodes (15): SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, SocialQuotaExceeded, StoryCleaner, CreateContext, PostType, {closure#10}() (+7 more)

### Community 41 - "App\Social\Messages\MessageService"
Cohesion: 0.07
Nodes (14): {closure#2}(), {closure#4}(), {closure#6}(), {closure#1}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}() (+6 more)

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - "f"
Cohesion: 0.15
Nodes (62): {closure#15}(), adv_missions(), adv_trophies(), adv_xp(), {closure#1}(), {closure#12}(), {closure#14}(), {closure#22}() (+54 more)

### Community 44 - "groups.php"
Cohesion: 0.04
Nodes (8): {closure#10}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}(), {closure#11}()

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 46 - "WatchService"
Cohesion: 0.06
Nodes (7): WatchMatchCard, UnconfiguredProProvider, WatchProvider, WatchProviders, {closure#1}(), WatchService, {closure#59}()

### Community 47 - ".notFound"
Cohesion: 0.10
Nodes (12): {closure#13}(), {closure#14}(), {closure#15}(), {closure#66}(), {closure#68}(), {closure#69}(), {closure#74}(), {closure#4}() (+4 more)

### Community 48 - "CreateContext"
Cohesion: 0.03
Nodes (16): AbstractType, AchievementType, ChallengeType, DuelType, FantasyType, FindOpponentType, MatchType, MomentType (+8 more)

### Community 49 - "TeamService"
Cohesion: 0.08
Nodes (18): {closure#2}(), {closure#6}(), Ledger, {closure#3}(), {closure#1}(), PlayerPhoto, {closure#2}(), Money (+10 more)

### Community 50 - "DiscoveryResult"
Cohesion: 0.05
Nodes (13): DiscoveryResult, {closure#1}(), HtmlText, ApifyProvider, CalendarImportProvider, SearchProvider, SerpAPIProvider, SourceProvider (+5 more)

### Community 52 - ".input"
Cohesion: 0.04
Nodes (57): {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}() (+49 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.14
Nodes (3): {closure#37}(), FcmTokenRepository, PushService

### Community 55 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (3): NewsArticleWriter, {closure#2}(), {closure#3}()

### Community 56 - "GroupService"
Cohesion: 0.14
Nodes (3): {closure#1}(), {closure#5}(), GroupService

### Community 57 - "SourceRegistry"
Cohesion: 0.09
Nodes (7): DataOrchestrator, {closure#1}(), SourceRegistry, DARTIQO FANTASY – test datové proveditelnosti (Data Engine), Doporučení, Výsledky, Zjištění

### Community 58 - "tn"
Cohesion: 0.11
Nodes (6): at(), nn(), on(), sn, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (12): ct(), ge(), gs(), ls, ms(), ps(), rs, _s() (+4 more)

### Community 62 - "PlayerStats"
Cohesion: 0.13
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 63 - "OpenAiWebSearchProvider"
Cohesion: 0.06
Nodes (17): ConflictResolver, DataCache, OpenAiResponsesClient, OpenAiWebSearchProvider, Schemas, 11. Datové zdroje a automatický engine (fáze 2), Administrace `/app/admin/fantasy`, ADR-F9: GPT jen sbírá data, nikdy nerozhoduje (+9 more)

### Community 64 - "StrikeService"
Cohesion: 0.08
Nodes (5): AuditLog, RateLimitedException, RestrictedException, SafetyException, StrikeService

### Community 65 - "SocialService.php"
Cohesion: 0.05
Nodes (4): {closure#12}(), {closure#4}(), {closure#9}(), SocialPostTypes

### Community 67 - "n"
Cohesion: 0.10
Nodes (19): a(), aa(), afterDatasetsUpdate(), Di(), Do(), g(), _i(), ko (+11 more)

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.17
Nodes (12): {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}() (+4 more)

### Community 69 - ".insert"
Cohesion: 0.09
Nodes (10): {closure#2}(), {closure#1}(), {closure#3}(), ProDataImporter, {closure#2}(), {closure#2}(), {closure#3}(), {closure#4}() (+2 more)

### Community 71 - "RadarAdmin"
Cohesion: 0.08
Nodes (7): {closure#3}(), TournamentAdminController, {closure#4}(), RadarAdmin, {closure#50}(), {closure#51}(), {closure#52}()

### Community 72 - ".transaction"
Cohesion: 0.07
Nodes (11): CategoryEngine, {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), SocialOpponents, Herní kolo (+3 more)

### Community 73 - ".count"
Cohesion: 0.07
Nodes (15): {closure#7}(), {closure#9}(), {closure#2}(), {closure#5}(), {closure#8}(), {closure#9}(), TacticalReport, MatchHistory (+7 more)

### Community 74 - "ContentSnapshot"
Cohesion: 0.04
Nodes (11): BioAdapter, CommentAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter, StoryAdapter, {closure#1}(), ContentSnapshot (+3 more)

### Community 75 - ".conflict"
Cohesion: 0.11
Nodes (7): {closure#8}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#4}(), {closure#5}(), {closure#8}()

### Community 76 - "App\Fantasy\Tactical\PlayerIntelligence"
Cohesion: 0.06
Nodes (4): CalendarFileProvider, {closure#3}(), SeasonPlanner, {closure#10}()

### Community 77 - "e"
Cohesion: 0.08
Nodes (24): e(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), {closure#1}() (+16 more)

### Community 79 - "advanced.php"
Cohesion: 0.06
Nodes (20): PlayerMerger, {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}(), {closure#20}() (+12 more)

### Community 81 - "tournaments/run.php"
Cohesion: 0.10
Nodes (42): Engagement, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#18}() (+34 more)

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 84 - "BattleCard"
Cohesion: 0.13
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 87 - "DataAdmin"
Cohesion: 0.13
Nodes (5): {closure#3}(), {closure#3}(), DataAdmin, {closure#110}(), {closure#111}()

### Community 88 - "SocialService"
Cohesion: 0.03
Nodes (38): {closure#2}(), SocialRepository, {closure#28}(), {closure#5}(), SocialService, {closure#157}(), {closure#158}(), {closure#159}() (+30 more)

### Community 90 - ".edit"
Cohesion: 0.09
Nodes (17): SocialText, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}(), {closure#208}() (+9 more)

### Community 92 - "renderRegister"
Cohesion: 0.18
Nodes (18): api(), appPage(), avatarMarkup(), bindAvatar(), load(), bindCommon(), bindTraining(), cropPhoto() (+10 more)

### Community 93 - "package.json"
Cohesion: 0.14
Nodes (15): fs, postcss, tw, devDependencies, postcss@8.5.23, tailwindcss@4.2.1, @tailwindcss/postcss@4.2.1, name (+7 more)

### Community 94 - ".query"
Cohesion: 0.05
Nodes (18): {closure#1}(), JobRunner, {closure#1}(), {closure#2}(), {closure#2}(), {closure#1}(), MissionEngine, {closure#1}() (+10 more)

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
Cohesion: 0.07
Nodes (40): {closure#9}(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}() (+32 more)

### Community 99 - "MessageRepository"
Cohesion: 0.05
Nodes (18): {closure#1}(), {closure#10}(), {closure#2}(), {closure#8}(), {closure#9}(), {closure#25}(), {closure#28}(), {closure#7}() (+10 more)

### Community 100 - "DataProvider"
Cohesion: 0.11
Nodes (6): {closure#1}(), {closure#4}(), {closure#7}(), {closure#8}(), {closure#9}(), DataProvider

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.07
Nodes (4): MessageCards, {closure#1}(), {closure#1}(), {closure#14}()

### Community 102 - "App\Core\Database"
Cohesion: 0.03
Nodes (19): JobQueue, {closure#2}(), {closure#6}(), {closure#7}(), JobScheduler, {closure#1}(), EntryLists, {closure#1}() (+11 more)

### Community 104 - "fantasy/admin.php"
Cohesion: 0.15
Nodes (28): audits(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#16}() (+20 more)

### Community 106 - "App\Safety\SafetyShield"
Cohesion: 0.06
Nodes (17): ModerationProvider, OpenAiModeration, ProviderRejected, ProviderUnavailable, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter) (+9 more)

### Community 109 - "Claims"
Cohesion: 0.11
Nodes (8): ForbiddenException, Claims, {closure#1}(), Preferences, {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}()

### Community 112 - "DartsApiProvider"
Cohesion: 0.05
Nodes (6): DartConnectApiProvider, DartsApiProvider, ProviderUnavailable, ResultsFileProvider, SecretStore, {closure#108}()

### Community 113 - "battles.php"
Cohesion: 0.05
Nodes (11): {closure#4}(), CheckoutCard, {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#13}(), {closure#14}() (+3 more)

### Community 114 - "TurnajeOrgProvider"
Cohesion: 0.06
Nodes (3): CsoTerminovkaProvider, ListingProvider, TurnajeOrgProvider

### Community 115 - "FantasyController.php"
Cohesion: 0.07
Nodes (65): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}() (+57 more)

### Community 116 - "PdcDatasetValidator"
Cohesion: 0.05
Nodes (8): {closure#4}(), {closure#7}(), {closure#8}(), PdcDatasetValidator, GameDate, {closure#9}(), {closure#13}(), career_label()

### Community 117 - "AbstractCard"
Cohesion: 0.10
Nodes (3): AbstractCard, MatchResultCard, SystemEventCard

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 120 - "CareerDiagnostics"
Cohesion: 0.09
Nodes (15): CareerDiagnostics, 1. Výchozí stav projektu (analýza), 2. Rozhodnutí (ADR), 3. Datový model (fáze 1), 5. API, 6. Bezpečnost, 7. Provoz, ADR‑1: Oddělená databáze `dartiqo_carreer` (+7 more)

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "RuntimeException"
Cohesion: 0.09
Nodes (6): MomentController, MomentRepository, FileResponse, MomentPayload, MomentStorage, {closure#31}()

### Community 125 - "WikipediaParser"
Cohesion: 0.08
Nodes (4): WikipediaParser, {closure#4}(), {closure#5}(), {closure#6}()

### Community 126 - "TournamentCard"
Cohesion: 0.12
Nodes (5): TournamentCard, TournamentType, tournaments_db(), TournamentShare, {closure#47}()

### Community 127 - "DartScoresSync"
Cohesion: 0.12
Nodes (4): {closure#1}(), {closure#3}(), DartScoresSync, Text

### Community 128 - "FriendRepository"
Cohesion: 0.06
Nodes (8): FriendController, PeopleController, FriendController, GameController, TournamentPublicController, View, FriendRepository, FriendNotifier

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 134 - "TournamentHub"
Cohesion: 0.06
Nodes (6): Comments, Submissions, Geocoder, JobRunner, RateLimit, TournamentHub

### Community 135 - "PriceEngine"
Cohesion: 0.16
Nodes (8): {closure#1}(), PriceEngine, 12. Herní jádro, ekonomika a bodování (fáze 3–4), Bodování, Karty, Odměny, ceny, žebříčky, Rotace, Sestava a přestupy

### Community 136 - ".nowSql"
Cohesion: 0.09
Nodes (8): {closure#1}(), {closure#2}(), {closure#8}(), LeagueService, PastSeasonImporter, FantasyException, {closure#4}(), {closure#40}()

### Community 137 - "MatchRepository"
Cohesion: 0.06
Nodes (4): MatchController, LiveController, MatchRepository, MatchStats

### Community 139 - "tournaments/admin/_helpers.php"
Cohesion: 0.14
Nodes (12): {closure#1}(), fa_form(), fa_reason(), tr_ago(), tr_btn(), tr_date(), tr_form(), tr_here() (+4 more)

### Community 140 - "ClubLogos"
Cohesion: 0.18
Nodes (3): ClubLogos, LogoModeration, ShieldLogoModeration

### Community 143 - "PdcDataImporter"
Cohesion: 0.09
Nodes (6): PdcCatalogAdapter, {closure#1}(), {closure#4}(), PdcDataImporter, 5a. Data a simulační hodnoty, {closure#58}()

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 151 - "Finder"
Cohesion: 0.16
Nodes (3): Finder, BudgetExceeded, Regions

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 161 - "b"
Cohesion: 0.17
Nodes (6): b(), ce(), de, he(), Qs, te()

### Community 163 - "fantasy/schedule.php"
Cohesion: 0.11
Nodes (6): {closure#14}(), {closure#20}(), {closure#3}(), {closure#6}(), {closure#9}(), ds_card()

### Community 171 - "Dartiqo Career – roadmapa"
Cohesion: 0.14
Nodes (12): Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`), Fáze 2 – Playable Career ✅, Fáze 3 – Professional World ✅, Fáze 4 – Career Immersion ✅, Fáze 5 – Production Readiness, Rizika a závislosti zjištěné při analýze, Stav po fázích 2–4 (+4 more)

### Community 235 - "App\Fantasy\Progression\TrophyEngine"
Cohesion: 0.05
Nodes (10): {closure#1}(), ManagerLevel, {closure#1}(), ManagerXp, Divisions, HeadToHead, {closure#13}(), TrophyEngine (+2 more)

### Community 236 - "ok"
Cohesion: 0.31
Nodes (12): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+4 more)

### Community 238 - "data.php"
Cohesion: 0.33
Nodes (3): {closure#1}(), {closure#4}(), tr_link()

### Community 239 - "CareerException"
Cohesion: 0.05
Nodes (16): CareerEngine, {closure#1}(), {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}() (+8 more)

### Community 240 - "MatchEngine"
Cohesion: 0.08
Nodes (5): MatchEngine, {closure#3}(), OnlineX01, {closure#9}(), {closure#32}()

### Community 242 - ".fetch"
Cohesion: 0.05
Nodes (13): ClubProfiles, ShareCards, {closure#2}(), {closure#10}(), {closure#7}(), {closure#2}(), PremierLeagueFantasy, MessageAdapter (+5 more)

### Community 257 - "AvatarStorage"
Cohesion: 0.12
Nodes (3): AvatarAdapter, SafetyMaintenance, AvatarStorage

### Community 259 - "app"
Cohesion: 0.15
Nodes (8): FantasyAdminController, app(), asset(), auth(), bot_photo(), load_env_file(), url(), tsc_here()

### Community 260 - "security.php"
Cohesion: 0.13
Nodes (5): {closure#10}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#6}()

### Community 262 - "CareerQueries.php"
Cohesion: 0.12
Nodes (5): {closure#11}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}()

### Community 263 - "App\Fantasy\Scoring\ScoringEngine"
Cohesion: 0.09
Nodes (12): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#6}(), TacticalAdmin, ScoringEngine, PositionScoring (+4 more)

### Community 264 - "same"
Cohesion: 0.05
Nodes (106): career_db(), advanceUntilType(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}() (+98 more)

### Community 266 - "2. Rozhodnutí (ADR)"
Cohesion: 0.18
Nodes (10): 2. Rozhodnutí (ADR), ADR-F10: Server rozhoduje, klient zobrazuje, ADR-F1: Oddělená DB `dartiqo_fantasy`, ADR-F2: Integrita napříč DB v aplikační vrstvě, ADR-F3: Sdílená profesionální vrstva `pro_*`, ADR-F4: Peníze jako celé libry v `BIGINT`, ADR-F5: Append-only ledger, ADR-F6: Jeden klub na uživatele navždy (+2 more)

### Community 270 - ".scanVideo"
Cohesion: 0.19
Nodes (4): ExternalTools, ImageInspector, Ocr, VideoInspector

### Community 285 - ".fetchAll"
Cohesion: 0.06
Nodes (10): CareerPhotos, CareerQueries, {closure#5}(), {closure#3}(), NotificationSweep, {closure#5}(), GameweekCatalog, PlayerMarket (+2 more)

### Community 286 - "Notifier"
Cohesion: 0.16
Nodes (3): {closure#14}(), Notifier, Facts

### Community 287 - "fantasy/admin/_helpers.php"
Cohesion: 0.14
Nodes (6): {closure#3}(), fa_badge(), fa_check(), fa_json(), {closure#1}(), {closure#2}()

### Community 289 - "DartScoresFileProvider"
Cohesion: 0.14
Nodes (3): {closure#2}(), DartScoresFileProvider, {closure#31}()

### Community 290 - "DartScoresPage"
Cohesion: 0.20
Nodes (3): DartScoresPage, 7. Fáze 1 – Foundation (výsledek), {closure#44}()

### Community 292 - "DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost"
Cohesion: 0.14
Nodes (13): 1. Ověřená historie – BLOKUJE, 2. Výsledky syntetického modelu (3 semínka × 30 kol × 72 manažerů), 3. Návrhy změn pravidel (k rozhodnutí, NEJSOU zapnuté), 3a. Cenový index v2 (zapnuto), 4. Varianta: kapitál £88M + Major ×1,25 + rotace 4/10 (index v1, 3 semínka), 5. Zátěžový test (2 000 klubů, 3 kola, 8 souběžných procesů), 6. Bezpečnost (bod 29 zadání), 7. Tactical Five (syntetický model, 128 hráčů, 24 kol, 52 manažerů) (+5 more)

### Community 293 - "TACTICAL FIVE – podklady, stav a výsledky"
Cohesion: 0.17
Nodes (11): 1. Analýza existujícího řešení, 2. Seznam změněných mechanik, 3. Návrh databázových migrací, 4. Seznam ovlivněných souborů, 5. Technický plán, 6. Analýza rizik migrace, 7. Návrh automatizovaných testů, 8. Stav po implementaci (18. 12. 2026) (+3 more)

### Community 294 - "CareerMigrator"
Cohesion: 0.24
Nodes (6): CareerMigrator, {closure#2}(), {closure#3}(), {closure#5}(), {closure#3}(), {closure#4}()

### Community 298 - "Fantasy"
Cohesion: 0.03
Nodes (15): BudgetExceeded, {closure#10}(), Fantasy, SimulationCommunity, Clock, {closure#1}(), {closure#2}(), {closure#3}() (+7 more)

### Community 305 - "13. Pokročilé funkce (fáze 9)"
Cohesion: 0.25
Nodes (8): 13. Pokročilé funkce (fáze 9), Divize (`Community/Divisions`), Head-to-Head (`Community/HeadToHead`), Manager XP a trofeje (`Club/ManagerXp`, `Progression/XpLedger`, `Progression/TrophyEngine`), Mise kola (`Progression/MissionEngine`), Premier League Fantasy (`Special/PremierLeagueFantasy`), Scout (`Pro/Scout`), Testy

### Community 308 - "PlayerProfileFactory"
Cohesion: 0.14
Nodes (10): PlayerProfileFactory, WorldSeeder, 4. Moduly (`app/Career`), Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents (+2 more)

### Community 314 - "DARTIQO FANTASY – architektura"
Cohesion: 0.17
Nodes (11): 10. Provoz, 14. Tactical Five, 3. ER diagram, 5. API kontrakty, 8. Rizika a otevřené otázky, 9. Roadmapa, DARTIQO FANTASY – architektura, Hotovo ve fázi 1 (+3 more)

### Community 320 - ".show"
Cohesion: 0.22
Nodes (8): {closure#30}(), {closure#31}(), {closure#5}(), {closure#17}(), {closure#41}(), {closure#43}(), {closure#45}(), {closure#46}()

## Knowledge Gaps
- **169 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `FriendRepository`, `AvatarStorage`, `social/run.php`, `fantasy/run.php`, `TournamentEngine`, `CareerQueries.php`, `MatchRepository`, `SeasonEngine`, `2. Rozhodnutí (ADR)`, `SocialMediaStorage`, `DateTimeImmutable`, `PdcDataImporter`, `Fantasy.php`, `App\Safety\Admin\TrustCenter`, `DuelService`, `engagement.php`, `SocialPeople`, `SafetyShield`, `BattleService`, `.fetchAll`, `.json`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `safety/run.php`, `CareerMigrator`, `InvalidArgumentException`, `SocialMediaStorage`, `Fantasy`, `groups.php`, `OnlineMatchRepository`, `DartiqoCommunity`, `PlayerProfileFactory`, `PushService`, `NewsArticleWriter`, `PlayerStats`, `StrikeService`, `Application`, `App\Repositories\OnlineMatchRepository`, `.insert`, `.transaction`, `ContentSnapshot`, `UserRepository`, `FriendDossier`, `PlayerXp`, `SocialService`, `Closure`, `.query`, `App\Social\SocialPeople`, `App\Core\Database`, `App\Safety\SafetyShield`, `CareerException`, `MatchEngine`, `BlockService`, `.fetch`, `PdcDatasetValidator`, `CareerDiagnostics`, `RuntimeException`?**
  _High betweenness centrality (0.138) - this node is a cross-community bridge._
- **Are the 3 inferred relationships involving `Database` (e.g. with `1. Výchozí stav projektu (analýza)` and `1. Analýza existujícího projektu`) actually correct?**
  _`Database` has 3 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `fantasy_db()` connect `fantasy/run.php` to `community.php`, `app`, `fantasy/schedule.php`, `tactical.php`, `App\Core\Database`, `App\Fantasy\Scoring\ScoringEngine`, `fantasy/admin.php`, `.count`, `2. Rozhodnutí (ADR)`, `f`, `ok`, `App\Fantasy\Season\CategoryEngine`, `advanced.php`, `CreateContext`, `FantasyController.php`, `App\Safety\Admin\TrustCenter`?**
  _High betweenness centrality (0.028) - this node is a cross-community bridge._
- **Are the 96 inferred relationships involving `f()` (e.g. with `{closure#24}()` and `{closure#9}()`) actually correct?**
  _`f()` has 96 INFERRED edges - model-reasoned connections that need verification._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.020662768031189084 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `Request` to `FriendRepository`, `AvatarStorage`, `Database`, `.register`, `.all`, `MatchRepository`, `SocialController.php`, `PdcDataImporter`, `.json`, `TrustCenter`, `RankedLeagues`, `safety/run.php`, `InvalidArgumentException`, `.update`, `Router`, `.input`, `PushService`, `PageController`, `Application`, `LiveMatchPayload`, `UserRepository`, `App\Core\Request`, `CareerException`, `RuntimeException`?**
  _High betweenness centrality (0.028) - this node is a cross-community bridge._