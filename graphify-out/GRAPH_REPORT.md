# Graph Report - fantasy-tour-players  (2026-12-19)

## Corpus Check
- 694 files · ~694,246 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 13 file(s) not represented in the graph (top: (none) 11, .example 1, .plist 1)

## Summary
- 8090 nodes · 23120 edges · 320 communities (153 shown, 167 thin omitted)
- Extraction: 78% EXTRACTED · 22% INFERRED · 0% AMBIGUOUS · INFERRED: 5106 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `f7b0ec3e`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- chart.umd.min.js
- social/run.php
- 4. Moduly (`app/Career`)
- .requireUser
- An
- fantasy/run.php
- TournamentEngine
- GameAdmin
- messages.php
- .all
- safety/run.php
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
- NotificationService
- TrustCenter
- SocialChallenges
- RankedLeagues
- SafetySettings
- CareerDiagnostics
- tactical.php
- TournamentSettings
- .orchestrator
- TournamentRepository
- SeasonSimulator.php
- MessageRepository
- app.js
- f
- TextNormalizer
- jn
- WatchService
- .fetchAll
- CreateContext
- TeamService
- DiscoveryResult
- TournamentController.php
- Zt
- PushService
- TournamentHub
- career_db
- SourceRegistry
- tn
- rs
- MatchRepository
- MatchInsights
- PlayerStats
- PageController
- ClubService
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
- OpenAiWebSearchProvider
- bn
- App\Fantasy\Fantasy
- FriendDossier
- PlayerXp
- SocialService
- Closure
- .edit
- advanced.php
- renderRegister
- package.json
- .fetch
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
- DARTIQO FANTASY – architektura
- App\Safety\SafetyShield
- App\Fantasy\Season\CategoryEngine
- App\Fantasy\Tactical\TacticalMarket
- .time
- ManagerStrategy
- Cs
- DartsApiProvider
- battles.php
- TurnajeOrgProvider
- FantasyController.php
- PdcDatasetValidator
- App\Fantasy\Tactical\PlayerIntelligence
- ranked-ui.php
- Eo
- MessageRepository
- CareerWorldTest.php
- intro
- En
- MomentRepository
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
- .notFound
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
- .now
- phoneUI
- app-statistics.php
- safety/settings.php
- CareerMigrator
- App\Safety\Admin\TrustCenter
- career.js
- keywords.php
- e2e-api.php
- b
- applyHit
- ProDataImporter
- announce-local.sh
- board.js
- PositionScoring
- OnlineMatchRepository
- groups.php
- MissionEngine.php
- ok
- App\Core\Request
- data.php
- CareerException
- MatchEngine
- RankingEngine
- TournamentEngine.php
- admin/tournament.php
- AvatarAdapter
- fantasy/admin/sources.php
- app
- security.php
- CareerStateReader
- App\Fantasy\Data\MatchContract
- TacticalAdmin
- same
- 1. Výchozí stav projektu (analýza)
- ClubLogoAdapter
- .scanVideo
- Scout.php
- CareerQueries
- Claims
- fantasy/admin/_helpers.php
- DartScoresFileProvider
- DartScoresPage
- SocialMediaStorage
- DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost
- MatchHistory
- 2. Rozhodnutí (ADR)
- BlockService
- TACTICAL FIVE – podklady, stav a výsledky
- App\Core\Application
- FakeCommunity
- DartiqoCommunity
- PdcDataImporter.php
- .mean
- CategoryEngine
- GameweekEngine.php
- 13. Pokročilé funkce (fáze 9)
- helpers.php
- OnlinePresence
- Career Difficulty Scaling Implementation Plan
- ApiTokenRepository
- 12. Herní jádro, ekonomika a bodování (fáze 3–4)
- DartiqoStatsReader
- schedule.php
- matrix.php
- .setChip

## God Nodes (most connected - your core abstractions)
1. `Database` - 276 edges
2. `Request` - 240 edges
3. `fantasy_db()` - 141 edges
4. `f()` - 139 edges
5. `same()` - 118 edges
6. `MessageService` - 103 edges
7. `uuid()` - 98 edges
8. `OnlineMatchRepository` - 97 edges
9. `FantasyController` - 88 edges
10. `MessageRepository` - 87 edges

## Surprising Connections (you probably didn't know these)
- `ADR‑3: Migrace jen pro kariérní DB` --references--> `CareerMigrator`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Support/CareerMigrator.php
- `5. API` --references--> `CareerEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/CareerEngine.php
- `Workflow` --references--> `DecisionEngine`  [INFERRED]
  docs/SAFETY_SHIELD.md → app/Safety/Decision/DecisionEngine.php
- `6. Fáze 0 – Data Feasibility (výsledek)` --references--> `FantasyDataCollector`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Data/FantasyDataCollector.php
- `4. Doménové služby` --references--> `GameweekCatalog`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Gameweek/GameweekCatalog.php

## Import Cycles
- None detected.

## Communities (320 total, 167 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (108): {closure#10}(), {closure#101}(), {closure#103}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#11}(), {closure#110}() (+100 more)

### Community 2 - "4. Moduly (`app/Career`)"
Cohesion: 0.09
Nodes (10): CareerCalibration, CareerChronicle, CareerRules, CareerWorld, FinanceEngine, PlayerProfileFactory, SeasonCloser, WorldGenerator (+2 more)

### Community 3 - ".requireUser"
Cohesion: 0.06
Nodes (4): SocialController, SocialMessagesController, TournamentController, Request

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - "fantasy/run.php"
Cohesion: 0.05
Nodes (80): FixtureProvider, {closure#27}(), {closure#35}(), {closure#35}(), {closure#2}(), {closure#10}(), {closure#100}(), {closure#101}() (+72 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.07
Nodes (4): {closure#1}(), {closure#8}(), TournamentEngine, TournamentStages

### Community 8 - "messages.php"
Cohesion: 0.03
Nodes (53): {closure#10}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}(), {closure#10}() (+45 more)

### Community 9 - ".all"
Cohesion: 0.07
Nodes (28): CareerJson, CareerController, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}() (+20 more)

### Community 10 - "safety/run.php"
Cohesion: 0.04
Nodes (33): {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}(), SettingsEditor, {closure#1}(), check(), {closure#14}() (+25 more)

### Community 11 - "SocialMediaStorage"
Cohesion: 0.06
Nodes (21): SocialQuotaExceeded, StoryRepository, StoryService, {closure#255}(), {closure#256}(), {closure#257}(), {closure#258}(), {closure#259}() (+13 more)

### Community 12 - "Js"
Cohesion: 0.07
Nodes (4): Ae(), d(), Js, Xs()

### Community 13 - "SocialController.php"
Cohesion: 0.07
Nodes (53): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+45 more)

### Community 14 - "Ns"
Cohesion: 0.07
Nodes (10): As(), Bn(), _calculateBarValuePixels(), Ls(), Ns, g(), Rs(), rt() (+2 more)

### Community 15 - "DeterministicRandom"
Cohesion: 0.09
Nodes (6): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, {closure#1}()

### Community 16 - "FriendRepository"
Cohesion: 0.09
Nodes (3): FriendController, FriendController, FriendRepository

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - "DataValidator"
Cohesion: 0.11
Nodes (4): DataValidator, PlayerMatcher, {closure#1}(), {closure#2}()

### Community 20 - "MessageService"
Cohesion: 0.08
Nodes (10): {closure#6}(), MessageService, {closure#10}(), {closure#19}(), {closure#48}(), {closure#59}(), {closure#62}(), {closure#64}() (+2 more)

### Community 21 - "FantasySettings"
Cohesion: 0.09
Nodes (5): {closure#2}(), {closure#6}(), GameweekReadiness, UsageMeter, FantasySettings

### Community 22 - ".nowSql"
Cohesion: 0.09
Nodes (13): {closure#6}(), {closure#2}(), {closure#3}(), {closure#7}(), {closure#3}(), {closure#4}(), {closure#7}(), {closure#8}() (+5 more)

### Community 23 - "DuelService"
Cohesion: 0.06
Nodes (6): DuelCard, DuelChallenges, DuelRepository, {closure#3}(), DuelService, DuelType

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.08
Nodes (20): SocialNotifications, SocialPeople, StoryLayers, {closure#15}(), {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}() (+12 more)

### Community 26 - "SafetyShield"
Cohesion: 0.10
Nodes (4): AuditLog, {closure#1}(), SafetyShield, {closure#1}()

### Community 27 - "BattleService"
Cohesion: 0.07
Nodes (4): BattleRepository, BattleService, BattleView, BattleCard

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - ".lobbyOpponent"
Cohesion: 0.07
Nodes (27): {closure#202}(), {closure#203}(), {closure#204}(), {closure#205}(), {closure#210}(), {closure#211}(), {closure#212}(), {closure#213}() (+19 more)

### Community 31 - "TrustCenter"
Cohesion: 0.10
Nodes (3): SafetyAdminController, TrustCenter, {closure#36}()

### Community 32 - "SocialChallenges"
Cohesion: 0.10
Nodes (7): ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, {closure#188}(), {closure#189}(), {closure#190}()

### Community 33 - "RankedLeagues"
Cohesion: 0.10
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.07
Nodes (7): {closure#1}(), DecisionEngine, ImageInspector, Ocr, SafetySettings, Severity, SpamGuard

### Community 35 - "CareerDiagnostics"
Cohesion: 0.20
Nodes (4): CareerDiagnostics, {closure#30}(), {closure#53}(), {closure#62}()

### Community 36 - "tactical.php"
Cohesion: 0.06
Nodes (19): {closure#10}(), {closure#12}(), {closure#13}(), {closure#20}(), {closure#21}(), {closure#24}(), {closure#25}(), {closure#27}() (+11 more)

### Community 37 - "TournamentSettings"
Cohesion: 0.04
Nodes (14): Cache, Extractor, OpenAiClient, ProviderRegistry, ApifyProvider, FacebookDiscoveryProvider, OpenAIWebSearchProvider, PosterVisionProvider (+6 more)

### Community 38 - ".orchestrator"
Cohesion: 0.16
Nodes (8): BudgetExceeded, {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}()

### Community 39 - "TournamentRepository"
Cohesion: 0.06
Nodes (9): Distance, Deduplicator, {closure#1}(), ImportPipeline, VerificationEngine, {closure#1}(), SourceCatalog, Text (+1 more)

### Community 40 - "SeasonSimulator.php"
Cohesion: 0.08
Nodes (3): {closure#1}(), {closure#9}(), Positions

### Community 41 - "MessageRepository"
Cohesion: 0.06
Nodes (15): {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), GroupService, {closure#1}(), {closure#14}(), {closure#18}() (+7 more)

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - "f"
Cohesion: 0.16
Nodes (66): fantasy_db(), {closure#15}(), adv_missions(), adv_trophies(), adv_xp(), {closure#1}(), {closure#12}(), {closure#14}() (+58 more)

### Community 44 - "TextNormalizer"
Cohesion: 0.10
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 47 - ".fetchAll"
Cohesion: 0.04
Nodes (10): Divisions, HeadToHead, GameweekCatalog, PlayerMarket, {closure#13}(), TrophyEngine, PremierLeagueFantasy, TacticalMarket (+2 more)

### Community 48 - "CreateContext"
Cohesion: 0.02
Nodes (18): SocialPayload, AbstractType, AchievementType, ChallengeType, FindOpponentType, MatchType, PhotoType, PollType (+10 more)

### Community 49 - "TeamService"
Cohesion: 0.12
Nodes (10): {closure#3}(), {closure#6}(), PlayerPhoto, Money, {closure#11}(), {closure#3}(), {closure#8}(), {closure#9}() (+2 more)

### Community 50 - "DiscoveryResult"
Cohesion: 0.05
Nodes (12): DiscoveryResult, {closure#1}(), HtmlText, CalendarImportProvider, ManualImportProvider, Provider, SearchProvider, SerpAPIProvider (+4 more)

### Community 52 - "TournamentController.php"
Cohesion: 0.05
Nodes (32): {closure#10}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#19}(), {closure#20}(), {closure#21}() (+24 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.11
Nodes (4): {closure#37}(), FcmTokenRepository, FriendNotifier, PushService

### Community 55 - "TournamentHub"
Cohesion: 0.10
Nodes (4): Geocoder, JobRunner, Audit, TournamentHub

### Community 56 - "career_db"
Cohesion: 0.17
Nodes (23): career_db(), advanceUntilType(), {closure#28}(), {closure#29}(), {closure#44}(), {closure#55}(), {closure#7}(), {closure#8}() (+15 more)

### Community 57 - "SourceRegistry"
Cohesion: 0.07
Nodes (12): DataOrchestrator, FantasyDataCollector, ImportJournal, {closure#2}(), RankingImporter, ScopedProvider, SourceRegistry, 4. Doménové služby (+4 more)

### Community 58 - "tn"
Cohesion: 0.11
Nodes (6): at(), nn(), on(), sn, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (12): ct(), ge(), gs(), ls, ms(), ps(), rs, _s() (+4 more)

### Community 60 - "MatchRepository"
Cohesion: 0.09
Nodes (8): ApiController, DeviceController, MomentController, OnlineMatchController, RankedController, {closure#9}(), SafetyController, 1. Analýza existujícího projektu

### Community 64 - "ClubService"
Cohesion: 0.10
Nodes (8): {closure#66}(), {closure#2}(), {closure#3}(), ClubService, ManagerLevel, {closure#1}(), ManagerXp, XpLedger

### Community 65 - "SocialService.php"
Cohesion: 0.05
Nodes (5): {closure#12}(), {closure#4}(), {closure#5}(), {closure#9}(), SocialPostTypes

### Community 66 - "Application"
Cohesion: 0.05
Nodes (4): Application, Router, ADR‑1: Oddělená databáze `dartiqo_carreer`, ADR-F1: Oddělená DB `dartiqo_fantasy`

### Community 67 - "n"
Cohesion: 0.10
Nodes (19): a(), aa(), afterDatasetsUpdate(), Di(), Do(), g(), _i(), ko (+11 more)

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.11
Nodes (14): Database, {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}() (+6 more)

### Community 69 - "App\Controllers\Api\SafetyController"
Cohesion: 0.15
Nodes (3): ContentRejectedException, RestrictedException, SafetyException

### Community 70 - "CardContext"
Cohesion: 0.05
Nodes (8): AbstractCard, CardContext, DuelResultCard, MatchResultCard, StatsCard, SystemEventCard, DuelView, PlayerStats

### Community 71 - "RadarAdmin"
Cohesion: 0.08
Nodes (7): {closure#3}(), TournamentAdminController, {closure#4}(), RadarAdmin, {closure#50}(), {closure#51}(), {closure#52}()

### Community 72 - ".transaction"
Cohesion: 0.05
Nodes (15): {closure#1}(), {closure#3}(), {closure#6}(), {closure#7}(), {closure#8}(), DataProvider, {closure#1}(), {closure#2}() (+7 more)

### Community 73 - ".count"
Cohesion: 0.07
Nodes (14): SimulationReport, {closure#2}(), {closure#5}(), {closure#8}(), {closure#9}(), {closure#1}(), LineupOptimizer, TacticalAdvisor (+6 more)

### Community 74 - "ContentSnapshot"
Cohesion: 0.04
Nodes (12): BioAdapter, CommentAdapter, ContentAdapter, MessageAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter, ReporterScoped (+4 more)

### Community 75 - ".input"
Cohesion: 0.05
Nodes (48): {closure#1}(), {closure#10}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}() (+40 more)

### Community 76 - ".instance"
Cohesion: 0.08
Nodes (26): {closure#1}(), {closure#5}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}() (+18 more)

### Community 77 - "e"
Cohesion: 0.08
Nodes (23): e(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#1}() (+15 more)

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (4): NewsArticleWriter, {closure#1}(), {closure#2}(), {closure#3}()

### Community 80 - "DartiqoLiveProvider"
Cohesion: 0.09
Nodes (4): DartiqoLiveProvider, UnconfiguredProProvider, WatchProvider, {closure#1}()

### Community 81 - "tournaments/run.php"
Cohesion: 0.10
Nodes (42): ImportContext, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#18}() (+34 more)

### Community 82 - "OpenAiWebSearchProvider"
Cohesion: 0.09
Nodes (9): DataCache, OpenAiResponsesClient, OpenAiWebSearchProvider, Schemas, 6. Fáze 0 – Data Feasibility (výsledek), {closure#65}(), {closure#66}(), {closure#67}() (+1 more)

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 84 - "App\Fantasy\Fantasy"
Cohesion: 0.07
Nodes (7): {closure#1}(), {closure#6}(), PastSeasonImporter, {closure#2}(), {closure#4}(), {closure#1}(), Herní kolo

### Community 88 - "SocialService"
Cohesion: 0.04
Nodes (21): SocialRepository, {closure#28}(), SocialService, {closure#35}(), {closure#157}(), {closure#158}(), {closure#159}(), {closure#161}() (+13 more)

### Community 90 - ".edit"
Cohesion: 0.06
Nodes (25): SocialText, {closure#30}(), {closure#31}(), {closure#5}(), {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}() (+17 more)

### Community 91 - "advanced.php"
Cohesion: 0.07
Nodes (21): {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}(), {closure#20}(), {closure#23}() (+13 more)

### Community 92 - "renderRegister"
Cohesion: 0.18
Nodes (18): api(), appPage(), avatarMarkup(), bindAvatar(), load(), bindCommon(), bindTraining(), cropPhoto() (+10 more)

### Community 93 - "package.json"
Cohesion: 0.14
Nodes (15): fs, postcss, tw, devDependencies, postcss@8.5.23, tailwindcss@4.2.1, @tailwindcss/postcss@4.2.1, name (+7 more)

### Community 94 - ".fetch"
Cohesion: 0.04
Nodes (33): {closure#10}(), {closure#2}(), {closure#9}(), {closure#1}(), {closure#1}(), {closure#1}(), {closure#1}(), {closure#8}() (+25 more)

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
Nodes (40): FantasyType, {closure#9}(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}() (+32 more)

### Community 99 - "Submissions"
Cohesion: 0.11
Nodes (5): {closure#22}(), {closure#26}(), Comments, Submissions, RateLimit

### Community 100 - "engine"
Cohesion: 0.10
Nodes (26): {closure#12}(), {closure#22}(), {closure#23}(), {closure#24}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#32}() (+18 more)

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.05
Nodes (8): {closure#1}(), {closure#2}(), MessageCards, {closure#1}(), {closure#1}(), WatchProviders, Engagement, {closure#14}()

### Community 102 - "App\Core\Database"
Cohesion: 0.05
Nodes (17): JobQueue, JobScheduler, Ledger, PlayerMerger, {closure#4}(), LeaderboardService, PositionPricing, {closure#2}() (+9 more)

### Community 104 - "fantasy/admin.php"
Cohesion: 0.15
Nodes (28): audits(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#16}() (+20 more)

### Community 105 - "DARTIQO FANTASY – architektura"
Cohesion: 0.14
Nodes (12): 10. Provoz, 14. Tactical Five, 3. ER diagram, 5. API kontrakty, 7. Fáze 1 – Foundation (výsledek), 8. Rizika a otevřené otázky, 9. Roadmapa, DARTIQO FANTASY – architektura (+4 more)

### Community 106 - "App\Safety\SafetyShield"
Cohesion: 0.07
Nodes (8): ModerationProvider, OpenAiModeration, OpenAiTranscriber, ProviderRejected, ProviderUnavailable, Testy, FakeModeration, {closure#13}()

### Community 109 - ".time"
Cohesion: 0.09
Nodes (5): Notifier, Facts, BudgetExceeded, Regions, {closure#2}()

### Community 110 - "ManagerStrategy"
Cohesion: 0.07
Nodes (5): ManagerStrategy, Rng, {closure#15}(), {closure#3}(), SyntheticDataset

### Community 112 - "DartsApiProvider"
Cohesion: 0.06
Nodes (6): DartConnectApiProvider, DartsApiProvider, ProviderUnavailable, ResultsFileProvider, SecretStore, {closure#108}()

### Community 113 - "battles.php"
Cohesion: 0.05
Nodes (11): {closure#4}(), CheckoutCard, {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#13}(), {closure#14}() (+3 more)

### Community 114 - "TurnajeOrgProvider"
Cohesion: 0.06
Nodes (3): CsoTerminovkaProvider, ListingProvider, TurnajeOrgProvider

### Community 115 - "FantasyController.php"
Cohesion: 0.06
Nodes (73): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+65 more)

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 120 - "MessageRepository"
Cohesion: 0.05
Nodes (9): {closure#2}(), MessageRepository, MessageRules, {closure#17}(), SocialPush, {closure#45}(), {closure#63}(), {closure#72}() (+1 more)

### Community 121 - "CareerWorldTest.php"
Cohesion: 0.07
Nodes (18): {closure#11}(), {closure#13}(), {closure#14}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#22}(), {closure#23}() (+10 more)

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.08
Nodes (5): MomentRepository, MomentPayload, MomentStorage, {closure#31}(), MomentType

### Community 125 - "WikipediaParser"
Cohesion: 0.08
Nodes (4): WikipediaParser, {closure#4}(), {closure#5}(), {closure#6}()

### Community 126 - "SeasonCalendarImporter"
Cohesion: 0.27
Nodes (3): {closure#1}(), SeasonCalendarImporter, Herní kola z kalendáře

### Community 127 - "App\Fantasy\Support\FantasyException"
Cohesion: 0.06
Nodes (4): {closure#4}(), {closure#1}(), {closure#1}(), {closure#6}()

### Community 128 - "UserRepository"
Cohesion: 0.06
Nodes (7): AuthController, PeopleController, AuthController, ProfileController, Auth, UserRepository, ProfileService

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 133 - "DataAdmin"
Cohesion: 0.14
Nodes (4): {closure#3}(), DataAdmin, {closure#110}(), {closure#111}()

### Community 134 - "TournamentCard"
Cohesion: 0.12
Nodes (5): TournamentCard, TournamentType, tournaments_db(), TournamentShare, {closure#47}()

### Community 136 - ".notFound"
Cohesion: 0.07
Nodes (6): {closure#8}(), {closure#1}(), ClubProfiles, Community, LeagueService, ShareCards

### Community 137 - "MatchRepository"
Cohesion: 0.05
Nodes (9): LiveMatchController, MatchController, GameController, LiveController, TournamentPublicController, View, MatchRepository, MatchStats (+1 more)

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
Cohesion: 0.13
Nodes (6): PdcCatalogAdapter, PdcDataImporter, 5a. Data a simulační hodnoty, {closure#58}(), {closure#59}(), {closure#60}()

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 151 - "CareerMigrator"
Cohesion: 0.24
Nodes (6): CareerMigrator, {closure#2}(), {closure#3}(), {closure#5}(), {closure#3}(), {closure#4}()

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 161 - "b"
Cohesion: 0.17
Nodes (6): b(), ce(), de, he(), Qs, te()

### Community 171 - "PositionScoring"
Cohesion: 0.12
Nodes (5): MissionEngine, ScoringEngine, PositionScoring, RotationEngine, 1. Analýza existujícího řešení

### Community 234 - "groups.php"
Cohesion: 0.06
Nodes (3): MessageCard, {closure#11}(), {closure#20}()

### Community 236 - "ok"
Cohesion: 0.24
Nodes (16): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+8 more)

### Community 238 - "data.php"
Cohesion: 0.33
Nodes (3): {closure#1}(), {closure#4}(), tr_link()

### Community 239 - "CareerException"
Cohesion: 0.07
Nodes (11): CareerEngine, {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}(), CareerViews, CareerException (+3 more)

### Community 240 - "MatchEngine"
Cohesion: 0.08
Nodes (10): MatchEngine, OnlineX01, Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`), Fáze 1 – Foundation ✅ (tato větev), Fáze 2 – Playable Career ✅, Fáze 4 – Career Immersion ✅, Fáze 5 – Production Readiness (+2 more)

### Community 241 - "RankingEngine"
Cohesion: 0.10
Nodes (5): {closure#2}(), {closure#3}(), QualificationEngine, RankingEngine, Fáze 3 – Professional World ✅

### Community 242 - "TournamentEngine.php"
Cohesion: 0.05
Nodes (17): CalendarEngine, {closure#1}(), {closure#3}(), {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine (+9 more)

### Community 257 - "AvatarAdapter"
Cohesion: 0.13
Nodes (3): AvatarAdapter, SafetyMaintenance, AvatarStorage

### Community 259 - "app"
Cohesion: 0.21
Nodes (3): FantasyAdminController, app(), tsc_here()

### Community 260 - "security.php"
Cohesion: 0.13
Nodes (5): {closure#10}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#6}()

### Community 261 - "CareerStateReader"
Cohesion: 0.17
Nodes (4): {closure#1}(), CareerStateReader, SaveGameEngine, CareerAccess

### Community 262 - "App\Fantasy\Data\MatchContract"
Cohesion: 0.11
Nodes (10): ConflictResolver, {closure#1}(), MatchContract, 11. Datové zdroje a automatický engine (fáze 2), Administrace `/app/admin/fantasy`, Architektura, CRON, Kontrakt dat (+2 more)

### Community 263 - "TacticalAdmin"
Cohesion: 0.12
Nodes (7): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#6}(), TacticalAdmin, TacticalReport

### Community 264 - "same"
Cohesion: 0.11
Nodes (39): {closure#1}(), {closure#10}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}() (+31 more)

### Community 266 - "1. Výchozí stav projektu (analýza)"
Cohesion: 0.17
Nodes (10): 1. Výchozí stav projektu (analýza), 3. Datový model (fáze 1), 5. API, 6. Bezpečnost, 7. Provoz, Dartiqo Career – architektura, Dartiqo, Databáze (+2 more)

### Community 285 - "CareerQueries"
Cohesion: 0.07
Nodes (11): CareerPhotos, CareerQueries, {closure#11}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+3 more)

### Community 286 - "Claims"
Cohesion: 0.18
Nodes (7): ForbiddenException, Claims, {closure#1}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}()

### Community 287 - "fantasy/admin/_helpers.php"
Cohesion: 0.14
Nodes (6): {closure#3}(), fa_badge(), fa_check(), fa_json(), {closure#1}(), {closure#2}()

### Community 291 - "SocialMediaStorage"
Cohesion: 0.07
Nodes (13): SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, StoryCleaner, CreateContext, {closure#10}(), {closure#11}(), {closure#12}() (+5 more)

### Community 292 - "DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost"
Cohesion: 0.14
Nodes (13): 1. Ověřená historie – BLOKUJE, 2. Výsledky syntetického modelu (3 semínka × 30 kol × 72 manažerů), 3. Návrhy změn pravidel (k rozhodnutí, NEJSOU zapnuté), 3a. Cenový index v2 (zapnuto), 4. Varianta: kapitál £88M + Major ×1,25 + rotace 4/10 (index v1, 3 semínka), 5. Zátěžový test (2 000 klubů, 3 kola, 8 souběžných procesů), 6. Bezpečnost (bod 29 zadání), 7. Tactical Five (syntetický model, 128 hráčů, 24 kol, 52 manažerů) (+5 more)

### Community 294 - "2. Rozhodnutí (ADR)"
Cohesion: 0.17
Nodes (11): Clock, 2. Rozhodnutí (ADR), ADR-F10: Server rozhoduje, klient zobrazuje, ADR-F2: Integrita napříč DB v aplikační vrstvě, ADR-F3: Sdílená profesionální vrstva `pro_*`, ADR-F4: Peníze jako celé libry v `BIGINT`, ADR-F5: Append-only ledger, ADR-F6: Jeden klub na uživatele navždy (+3 more)

### Community 297 - "TACTICAL FIVE – podklady, stav a výsledky"
Cohesion: 0.18
Nodes (10): 2. Seznam změněných mechanik, 3. Návrh databázových migrací, 4. Seznam ovlivněných souborů, 5. Technický plán, 6. Analýza rizik migrace, 7. Návrh automatizovaných testů, 8. Stav po implementaci (18. 12. 2026), Co čeká (+2 more)

### Community 298 - "App\Core\Application"
Cohesion: 0.04
Nodes (9): {closure#9}(), Fantasy, SimulationCommunity, SimulationDatabase, {closure#1}(), {closure#3}(), lt_stats(), {closure#2}() (+1 more)

### Community 304 - "GameweekEngine.php"
Cohesion: 0.05
Nodes (4): {closure#1}(), {closure#8}(), {closure#7}(), Text

### Community 305 - "13. Pokročilé funkce (fáze 9)"
Cohesion: 0.25
Nodes (8): 13. Pokročilé funkce (fáze 9), Divize (`Community/Divisions`), Head-to-Head (`Community/HeadToHead`), Manager XP a trofeje (`Club/ManagerXp`, `Progression/XpLedger`, `Progression/TrophyEngine`), Mise kola (`Progression/MissionEngine`), Premier League Fantasy (`Special/PremierLeagueFantasy`), Scout (`Pro/Scout`), Testy

### Community 306 - "helpers.php"
Cohesion: 0.38
Nodes (5): asset(), auth(), bot_photo(), load_env_file(), url()

### Community 308 - "Career Difficulty Scaling Implementation Plan"
Cohesion: 0.29
Nodes (6): Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents, Task 3: Show real values and difficulty labels in the app

### Community 313 - "12. Herní jádro, ekonomika a bodování (fáze 3–4)"
Cohesion: 0.33
Nodes (6): 12. Herní jádro, ekonomika a bodování (fáze 3–4), Bodování, Karty, Odměny, ceny, žebříčky, Rotace, Sestava a přestupy

### Community 317 - "schedule.php"
Cohesion: 0.50
Nodes (3): {closure#1}(), {closure#2}(), {closure#3}()

## Knowledge Gaps
- **167 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `App\Repositories\OnlineMatchRepository` to `UserRepository`, `AvatarAdapter`, `4. Moduly (`app/Career`)`, `social/run.php`, `CareerStateReader`, `TournamentEngine`, `messages.php`, `MatchRepository`, `safety/run.php`, `SocialMediaStorage`, `1. Výchozí stav projektu (analýza)`, `PdcDataImporter`, `FriendRepository`, `CareerMigrator`, `DuelService`, `App\Safety\Admin\TrustCenter`, `SafetyShield`, `BattleService`, `engagement.php`, `CareerQueries`, `SocialPeople`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `CareerDiagnostics`, `SocialMediaStorage`, `DateTimeImmutable`, `BlockService`, `App\Core\Application`, `DartiqoCommunity`, `PdcDataImporter.php`, `OnlineMatchRepository`, `.fetchAll`, `ApiTokenRepository`, `PushService`, `MatchRepository.php`, `DartiqoStatsReader`, `MatchRepository`, `PlayerStats`, `Application`, `CardContext`, `.transaction`, `.count`, `ContentSnapshot`, `NewsArticleWriter`, `FriendDossier`, `PlayerXp`, `TournamentEngine.php`, `SocialService`, `Closure`, `.fetch`, `App\Social\SocialPeople`, `App\Core\Database`, `App\Safety\SafetyShield`, `CareerException`, `MatchEngine`, `RankingEngine`, `TournamentEngine.php`, `MomentRepository`?**
  _High betweenness centrality (0.143) - this node is a cross-community bridge._
- **Are the 3 inferred relationships involving `Database` (e.g. with `1. Výchozí stav projektu (analýza)` and `1. Analýza existujícího projektu`) actually correct?**
  _`Database` has 3 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `Application` connect `Application` to `UserRepository`, `AvatarAdapter`, `social/run.php`, `.requireUser`, `App\Repositories\OnlineMatchRepository`, `app`, `same`, `App\Core\Application`, `1. Výchozí stav projektu (analýza)`, `safety/run.php`, `MomentRepository`, `helpers.php`, `TournamentHub`, `MatchRepository`?**
  _High betweenness centrality (0.045) - this node is a cross-community bridge._
- **Are the 138 inferred relationships involving `fantasy_db()` (e.g. with `{closure#50}()` and `{closure#51}()`) actually correct?**
  _`fantasy_db()` has 138 INFERRED edges - model-reasoned connections that need verification._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.02215451025201549 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `.requireUser` to `UserRepository`, `AvatarAdapter`, `.all`, `MatchRepository`, `SocialController.php`, `PdcDataImporter`, `FriendRepository`, `TrustCenter`, `RankedLeagues`, `OnlineMatchRepository`, `ApiTokenRepository`, `PushService`, `MatchRepository`, `PageController`, `Application`, `.input`, `.instance`, `App\Core\Request`, `CareerException`, `MomentRepository`?**
  _High betweenness centrality (0.040) - this node is a cross-community bridge._