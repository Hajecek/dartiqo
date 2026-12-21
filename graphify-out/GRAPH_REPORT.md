# Graph Report - poster-off  (2026-12-21)

## Corpus Check
- 704 files · ~715,351 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 13 file(s) not represented in the graph (top: (none) 11, .example 1, .plist 1)

## Summary
- 8206 nodes · 23459 edges · 322 communities (141 shown, 181 thin omitted)
- Extraction: 78% EXTRACTED · 22% INFERRED · 0% AMBIGUOUS · INFERRED: 5196 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `f6a951c3`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- chart.umd.min.js
- social/run.php
- .query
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
- DartScoresSync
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
- .input
- App\Social\Messages\MessageService
- app.js
- f
- groups.php
- jn
- WatchService
- ShareCards
- CreateContext
- TeamService
- DiscoveryResult
- App\Controllers\Api\TournamentController
- Zt
- PushService
- CareerWorldTest.php
- Facts
- SourceRegistry
- tn
- rs
- PageController
- MatchInsights
- PlayerStats
- SecretStore
- StrikeService
- SocialService.php
- Database
- n
- OnlinePresence
- ProDataImporter
- CardContext
- RadarAdmin
- SocialOpponents
- .count
- ContentSnapshot
- .query
- App\Fantasy\Tactical\PlayerIntelligence
- e
- LiveMatchPayload
- SafetyShield.php
- DartiqoLiveProvider
- tournaments/run.php
- UserRepository
- bn
- BattleCard
- FriendDossier
- PlayerXp
- CareerException
- SocialService
- Closure
- career_db
- DuelCard
- renderRegister
- package.json
- TextNormalizer
- url
- checkout.js
- ui.php
- community.php
- MessageRepository
- .edit
- App\Social\SocialPeople
- TacticalStats
- SeasonSimulator
- fantasy/admin.php
- Auth
- App\Safety\SafetyShield
- App\Fantasy\Season\CategoryEngine
- App\Fantasy\Tactical\TacticalMarket
- .seasonId
- SyntheticDataset
- Cs
- SeasonPlanner
- battles.php
- TurnajeOrgProvider
- FantasyController.php
- PdcDatasetValidator
- security.php
- ranked-ui.php
- Eo
- CareerDiagnostics
- SeasonSimulator.php
- intro
- En
- RuntimeException
- WikipediaParser
- TournamentHub
- .sendToGroup
- FriendRepository
- player-games.php
- app-career.php
- public/dashboard.php
- App\Fantasy\Progression\MissionEngine
- Submissions
- PriceEngine
- .nowSql
- MatchRepository
- MessageAttachments
- tournaments/admin/_helpers.php
- CsoTerminovkaProvider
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
- App\Fantasy\Progression\TrophyEngine
- App\Safety\Admin\TrustCenter
- career.js
- keywords.php
- e2e-api.php
- b
- applyHit
- fantasy/schedule.php
- announce-local.sh
- board.js
- QualificationEngine.php
- OnlineMatchRepository
- ClubLogos
- ok
- App\Core\Request
- data.php
- CareerException
- MatchEngine
- BlockService
- TournamentEngine.php
- admin/tournament.php
- CategoryEngine
- fantasy/admin/sources.php
- app
- SafetyAdminController
- .register
- CareerQueries
- 4. Doménové služby
- engine
- 2. Rozhodnutí (ADR)
- MessageAdapter
- .scanVideo
- ManagerXp
- .fetchAll
- Notifier
- fantasy/admin/_helpers.php
- DartScoresFileProvider
- DartsApiProvider
- .present
- DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost
- OpenAiWebSearchProvider
- CareerMigrator
- Scout.php
- .run
- App\Core\Database
- FakeCommunity
- .notFound
- PlayerIntelligence
- SocialGroupsController
- Provider
- 13. Pokročilé funkce (fáze 9)
- OnlineMatchRepository
- PlayerProfileFactory
- 1. Výchozí stav projektu (analýza)
- DARTIQO FANTASY – architektura
- MatchHistory
- matrix.php
- .storeExpected
- .show
- Career Difficulty Scaling Implementation Plan
- MessageInvites
- SyntheticDataset.php

## God Nodes (most connected - your core abstractions)
1. `Database` - 276 edges
2. `Request` - 240 edges
3. `fantasy_db()` - 146 edges
4. `f()` - 146 edges
5. `same()` - 112 edges
6. `MessageService` - 103 edges
7. `uuid()` - 98 edges
8. `OnlineMatchRepository` - 97 edges
9. `FantasyController` - 88 edges
10. `MessageRepository` - 87 edges

## Surprising Connections (you probably didn't know these)
- `ADR-F10: Server rozhoduje, klient zobrazuje` --references--> `Clock`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Support/Clock.php
- `5. API` --references--> `CareerEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/CareerEngine.php
- `ADR‑3: Migrace jen pro kariérní DB` --references--> `CareerMigrator`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Support/CareerMigrator.php
- `Workflow` --references--> `DecisionEngine`  [INFERRED]
  docs/SAFETY_SHIELD.md → app/Safety/Decision/DecisionEngine.php
- `4. Moduly (`app/Career`)` --references--> `CalendarEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/CalendarEngine.php

## Import Cycles
- None detected.

## Communities (322 total, 181 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (114): {closure#10}(), {closure#101}(), {closure#103}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#11}(), {closure#110}() (+106 more)

### Community 2 - ".query"
Cohesion: 0.05
Nodes (12): HeadToHead, {closure#2}(), {closure#1}(), MissionEngine, {closure#4}(), {closure#2}(), {closure#3}(), {closure#4}() (+4 more)

### Community 3 - "App\Controllers\Api\SocialWatchController"
Cohesion: 0.33
Nodes (4): {closure#1}(), {closure#2}(), {closure#3}(), SocialWatchController

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - "fantasy/run.php"
Cohesion: 0.06
Nodes (93): FixtureProvider, fantasy_db(), {closure#24}(), {closure#28}(), {closure#1}(), {closure#11}(), {closure#17}(), {closure#35}() (+85 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.06
Nodes (18): FinanceEngine, {closure#1}(), TournamentEngine, TournamentStages, {closure#2}(), {closure#7}(), {closure#1}(), {closure#2}() (+10 more)

### Community 7 - ".invalid"
Cohesion: 0.04
Nodes (15): {closure#3}(), DataAdmin, {closure#4}(), {closure#6}(), {closure#8}(), {closure#9}(), GameAdmin, {closure#1}() (+7 more)

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (54): ContentRejectedException, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#24}() (+46 more)

### Community 9 - ".all"
Cohesion: 0.06
Nodes (30): CareerJson, CareerViews, CareerController, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}() (+22 more)

### Community 10 - "SeasonEngine"
Cohesion: 0.06
Nodes (18): CalendarEngine, {closure#1}(), {closure#3}(), {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine (+10 more)

### Community 11 - "SocialMediaStorage"
Cohesion: 0.03
Nodes (41): {closure#48}(), {closure#49}(), SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, SocialQuotaExceeded, StoryCleaner, StoryRepository (+33 more)

### Community 12 - "Js"
Cohesion: 0.07
Nodes (4): Ae(), d(), Js, Xs()

### Community 13 - "SocialController.php"
Cohesion: 0.08
Nodes (50): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+42 more)

### Community 14 - "Ns"
Cohesion: 0.07
Nodes (10): As(), Bn(), _calculateBarValuePixels(), Ls(), Ns, g(), Rs(), rt() (+2 more)

### Community 15 - "DeterministicRandom"
Cohesion: 0.10
Nodes (6): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, {closure#1}()

### Community 16 - "DartScoresSync"
Cohesion: 0.09
Nodes (5): DartScoresEvent, {closure#1}(), {closure#3}(), DartScoresSync, Text

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - ".insert"
Cohesion: 0.04
Nodes (22): {closure#1}(), {closure#4}(), {closure#7}(), {closure#8}(), {closure#9}(), DataProvider, DataValidator, {closure#1}() (+14 more)

### Community 20 - "MessageService"
Cohesion: 0.06
Nodes (11): {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), MessageService, {closure#10}(), {closure#19}() (+3 more)

### Community 21 - "FantasySettings"
Cohesion: 0.05
Nodes (13): {closure#3}(), JobQueue, {closure#1}(), JobRunner, {closure#2}(), {closure#6}(), {closure#7}(), JobScheduler (+5 more)

### Community 22 - "Request"
Cohesion: 0.06
Nodes (6): SocialController, {closure#19}(), {closure#20}(), {closure#21}(), TournamentController, Request

### Community 23 - "DuelService"
Cohesion: 0.11
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.08
Nodes (19): SocialNotifications, SocialPeople, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}(), {closure#240}() (+11 more)

### Community 26 - "SafetyShield"
Cohesion: 0.10
Nodes (5): SafetyMaintenance, {closure#1}(), SafetyShield, {closure#27}(), {closure#28}()

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - ".json"
Cohesion: 0.09
Nodes (7): AuthController, OnlineMatchController, RankedController, {closure#6}(), {closure#7}(), {closure#9}(), SafetyController

### Community 30 - "SocialPayload"
Cohesion: 0.07
Nodes (6): SocialPayload, PollType, ThisOrThatType, {closure#35}(), {closure#50}(), {closure#54}()

### Community 32 - "SocialChallenges"
Cohesion: 0.08
Nodes (9): {closure#1}(), ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, record_challenge_match(), {closure#188}(), {closure#189}() (+1 more)

### Community 33 - "RankedLeagues"
Cohesion: 0.11
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.08
Nodes (7): {closure#1}(), DecisionEngine, ImageInspector, Ocr, SafetySettings, Severity, SpamGuard

### Community 35 - "safety/run.php"
Cohesion: 0.04
Nodes (48): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+40 more)

### Community 36 - "tactical.php"
Cohesion: 0.07
Nodes (21): TacticalAdmin, {closure#10}(), {closure#12}(), {closure#13}(), {closure#15}(), {closure#20}(), {closure#21}(), {closure#24}() (+13 more)

### Community 37 - "TournamentSettings"
Cohesion: 0.04
Nodes (15): Cache, Extractor, OpenAiClient, ProviderRegistry, ApifyProvider, FacebookDiscoveryProvider, OpenAIWebSearchProvider, PosterVisionProvider (+7 more)

### Community 39 - "TournamentRepository"
Cohesion: 0.06
Nodes (10): Distance, Geocoder, Deduplicator, ImportContext, {closure#1}(), ImportPipeline, VerificationEngine, BudgetExceeded (+2 more)

### Community 40 - ".input"
Cohesion: 0.08
Nodes (28): {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}() (+20 more)

### Community 41 - "App\Social\Messages\MessageService"
Cohesion: 0.06
Nodes (17): {closure#1}(), {closure#2}(), {closure#4}(), {closure#5}(), {closure#6}(), GroupService, {closure#1}(), {closure#17}() (+9 more)

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - "f"
Cohesion: 0.16
Nodes (59): {closure#15}(), adv_missions(), adv_trophies(), adv_xp(), {closure#1}(), {closure#12}(), {closure#14}(), {closure#22}() (+51 more)

### Community 44 - "groups.php"
Cohesion: 0.04
Nodes (8): {closure#10}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}(), {closure#20}()

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 46 - "WatchService"
Cohesion: 0.07
Nodes (6): WatchMatchCard, UnconfiguredProProvider, WatchProvider, WatchProviders, {closure#1}(), WatchService

### Community 48 - "CreateContext"
Cohesion: 0.03
Nodes (18): AbstractType, AchievementType, ChallengeType, CreateContext, DuelType, FindOpponentType, MatchType, MomentType (+10 more)

### Community 49 - "TeamService"
Cohesion: 0.07
Nodes (19): {closure#50}(), {closure#2}(), Ledger, {closure#3}(), {closure#1}(), PlayerPhoto, Money, Positions (+11 more)

### Community 50 - "DiscoveryResult"
Cohesion: 0.06
Nodes (12): DiscoveryResult, {closure#1}(), HtmlText, CalendarImportProvider, ListingProvider, SearchProvider, SourceProvider, {closure#1}() (+4 more)

### Community 52 - "App\Controllers\Api\TournamentController"
Cohesion: 0.06
Nodes (26): {closure#10}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#25}(), {closure#28}(), {closure#3}() (+18 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.10
Nodes (4): {closure#37}(), DartiqoCommunity, FcmTokenRepository, PushService

### Community 55 - "CareerWorldTest.php"
Cohesion: 0.09
Nodes (12): {closure#10}(), {closure#13}(), {closure#18}(), {closure#19}(), {closure#28}(), {closure#31}(), {closure#49}(), {closure#7}() (+4 more)

### Community 56 - "Facts"
Cohesion: 0.10
Nodes (8): ForbiddenException, Claims, {closure#1}(), Facts, {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}()

### Community 57 - "SourceRegistry"
Cohesion: 0.09
Nodes (8): DataOrchestrator, ScopedProvider, {closure#1}(), SourceRegistry, DARTIQO FANTASY – test datové proveditelnosti (Data Engine), Doporučení, Výsledky, Zjištění

### Community 58 - "tn"
Cohesion: 0.11
Nodes (6): at(), nn(), on(), sn, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (12): ct(), ge(), gs(), ls, ms(), ps(), rs, _s() (+4 more)

### Community 62 - "PlayerStats"
Cohesion: 0.13
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 63 - "SecretStore"
Cohesion: 0.05
Nodes (15): DartConnectApiProvider, DataCache, OpenAiResponsesClient, SecretStore, 4. Doménové služby, {closure#2}(), {closure#3}(), {closure#4}() (+7 more)

### Community 64 - "StrikeService"
Cohesion: 0.07
Nodes (7): {closure#5}(), AuditLog, {closure#1}(), RateLimitedException, RestrictedException, SafetyException, StrikeService

### Community 65 - "SocialService.php"
Cohesion: 0.05
Nodes (4): {closure#12}(), {closure#4}(), {closure#9}(), SocialPostTypes

### Community 66 - "Database"
Cohesion: 0.05
Nodes (9): DartiqoStatsReader, Application, Database, Router, ApiTokenRepository, RateLimiter, 1. Výchozí stav projektu (analýza), ADR‑1: Oddělená databáze `dartiqo_carreer` (+1 more)

### Community 67 - "n"
Cohesion: 0.10
Nodes (19): a(), aa(), afterDatasetsUpdate(), Di(), Do(), g(), _i(), ko (+11 more)

### Community 70 - "CardContext"
Cohesion: 0.08
Nodes (4): AbstractCard, CardContext, MatchResultCard, SystemEventCard

### Community 71 - "RadarAdmin"
Cohesion: 0.08
Nodes (8): {closure#3}(), TournamentAdminController, {closure#4}(), RadarAdmin, {closure#2}(), {closure#50}(), {closure#51}(), {closure#52}()

### Community 72 - "SocialOpponents"
Cohesion: 0.17
Nodes (6): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), SocialOpponents

### Community 73 - ".count"
Cohesion: 0.07
Nodes (13): SimulationReport, {closure#2}(), {closure#5}(), {closure#8}(), {closure#9}(), TacticalReport, {closure#1}(), LineupOptimizer (+5 more)

### Community 74 - "ContentSnapshot"
Cohesion: 0.04
Nodes (11): AvatarAdapter, BioAdapter, CommentAdapter, ContentAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter, StoryAdapter (+3 more)

### Community 75 - ".query"
Cohesion: 0.07
Nodes (14): GameweekReadiness, {closure#8}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#4}(), {closure#8}() (+6 more)

### Community 77 - "e"
Cohesion: 0.07
Nodes (26): e(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), {closure#1}() (+18 more)

### Community 81 - "tournaments/run.php"
Cohesion: 0.10
Nodes (44): Engagement, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#18}() (+36 more)

### Community 82 - "UserRepository"
Cohesion: 0.10
Nodes (3): ProfileController, UserRepository, ProfileService

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 84 - "BattleCard"
Cohesion: 0.14
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 87 - "CareerException"
Cohesion: 0.12
Nodes (4): NewsArticleWriter, CareerException, {closure#2}(), {closure#3}()

### Community 88 - "SocialService"
Cohesion: 0.03
Nodes (42): {closure#2}(), SocialRepository, {closure#28}(), {closure#5}(), SocialService, {closure#162}(), {closure#18}(), {closure#186}() (+34 more)

### Community 90 - "career_db"
Cohesion: 0.16
Nodes (43): career_db(), {closure#10}(), {closure#11}(), {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#28}() (+35 more)

### Community 92 - "renderRegister"
Cohesion: 0.18
Nodes (18): api(), appPage(), avatarMarkup(), bindAvatar(), load(), bindCommon(), bindTraining(), cropPhoto() (+10 more)

### Community 93 - "package.json"
Cohesion: 0.14
Nodes (15): fs, postcss, tw, devDependencies, postcss@8.5.23, tailwindcss@4.2.1, @tailwindcss/postcss@4.2.1, name (+7 more)

### Community 94 - "TextNormalizer"
Cohesion: 0.10
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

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
Cohesion: 0.03
Nodes (57): PlayerMerger, FantasyType, {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}() (+49 more)

### Community 99 - "MessageRepository"
Cohesion: 0.05
Nodes (16): {closure#1}(), {closure#10}(), {closure#2}(), {closure#8}(), {closure#9}(), {closure#25}(), {closure#28}(), {closure#7}() (+8 more)

### Community 100 - ".edit"
Cohesion: 0.09
Nodes (17): SocialText, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}(), {closure#208}() (+9 more)

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.06
Nodes (4): MessageCards, {closure#1}(), {closure#1}(), {closure#14}()

### Community 104 - "fantasy/admin.php"
Cohesion: 0.15
Nodes (27): audits(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#16}() (+19 more)

### Community 106 - "App\Safety\SafetyShield"
Cohesion: 0.08
Nodes (8): ModerationProvider, OpenAiModeration, OpenAiTranscriber, ProviderRejected, ProviderUnavailable, Testy, FakeModeration, {closure#13}()

### Community 107 - "App\Fantasy\Season\CategoryEngine"
Cohesion: 0.13
Nodes (3): VerifiedHistoryDataset, {closure#2}(), {closure#4}()

### Community 109 - ".seasonId"
Cohesion: 0.14
Nodes (18): {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#28}(), {closure#51}(), {closure#56}(), {closure#57}() (+10 more)

### Community 112 - "SeasonPlanner"
Cohesion: 0.15
Nodes (9): ConflictResolver, SeasonPlanner, 11. Datové zdroje a automatický engine (fáze 2), Administrace `/app/admin/fantasy`, Architektura, CRON, Kontrakt dat, Pravidla ověření (+1 more)

### Community 113 - "battles.php"
Cohesion: 0.05
Nodes (11): {closure#4}(), CheckoutCard, {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#13}(), {closure#14}() (+3 more)

### Community 115 - "FantasyController.php"
Cohesion: 0.09
Nodes (47): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#20}(), {closure#21}(), {closure#22}() (+39 more)

### Community 117 - "security.php"
Cohesion: 0.12
Nodes (7): {closure#10}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), sec_parallel()

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 120 - "CareerDiagnostics"
Cohesion: 0.22
Nodes (3): CareerDiagnostics, {closure#30}(), {closure#62}()

### Community 121 - "SeasonSimulator.php"
Cohesion: 0.10
Nodes (3): {closure#1}(), {closure#15}(), {closure#9}()

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "RuntimeException"
Cohesion: 0.09
Nodes (6): MomentController, MomentRepository, FileResponse, MomentPayload, MomentStorage, {closure#31}()

### Community 125 - "WikipediaParser"
Cohesion: 0.08
Nodes (4): WikipediaParser, {closure#4}(), {closure#5}(), {closure#6}()

### Community 126 - "TournamentHub"
Cohesion: 0.06
Nodes (8): TournamentCard, TournamentType, tournaments_db(), TournamentShare, JobRunner, Audit, TournamentHub, {closure#47}()

### Community 128 - "FriendRepository"
Cohesion: 0.06
Nodes (8): FriendController, PeopleController, FriendController, GameController, TournamentPublicController, View, FriendRepository, FriendNotifier

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 134 - "Submissions"
Cohesion: 0.12
Nodes (6): {closure#22}(), {closure#23}(), {closure#26}(), Comments, Submissions, RateLimit

### Community 136 - ".nowSql"
Cohesion: 0.07
Nodes (10): {closure#1}(), Community, {closure#1}(), {closure#8}(), LeagueService, NotificationService, NotificationSweep, PastSeasonImporter (+2 more)

### Community 137 - "MatchRepository"
Cohesion: 0.06
Nodes (9): ApiController, DeviceController, LiveMatchController, MatchController, LiveController, MatchRepository, MatchStats, 1. Analýza existujícího projektu (+1 more)

### Community 139 - "tournaments/admin/_helpers.php"
Cohesion: 0.14
Nodes (12): {closure#1}(), fa_form(), fa_reason(), tr_ago(), tr_btn(), tr_date(), tr_form(), tr_here() (+4 more)

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 143 - "PdcDataImporter"
Cohesion: 0.08
Nodes (7): PdcCatalogAdapter, {closure#1}(), {closure#4}(), PdcDataImporter, 5a. Data a simulační hodnoty, {closure#58}(), {closure#59}()

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 161 - "b"
Cohesion: 0.17
Nodes (6): b(), ce(), de, he(), Qs, te()

### Community 163 - "fantasy/schedule.php"
Cohesion: 0.08
Nodes (6): CalendarFileProvider, {closure#20}(), {closure#3}(), {closure#6}(), {closure#9}(), ds_card()

### Community 173 - "OnlineMatchRepository"
Cohesion: 0.12
Nodes (12): {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}() (+4 more)

### Community 235 - "ClubLogos"
Cohesion: 0.18
Nodes (3): ClubLogos, LogoModeration, ShieldLogoModeration

### Community 236 - "ok"
Cohesion: 0.31
Nodes (12): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+4 more)

### Community 238 - "data.php"
Cohesion: 0.33
Nodes (3): {closure#1}(), {closure#4}(), tr_link()

### Community 239 - "CareerException"
Cohesion: 0.05
Nodes (23): CareerEngine, {closure#1}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}(), CareerStateReader (+15 more)

### Community 240 - "MatchEngine"
Cohesion: 0.10
Nodes (7): {closure#10}(), {closure#9}(), MatchEngine, {closure#3}(), {closure#5}(), {closure#1}(), {closure#3}()

### Community 259 - "app"
Cohesion: 0.22
Nodes (7): FantasyAdminController, app(), asset(), auth(), bot_photo(), url(), tsc_here()

### Community 262 - "CareerQueries"
Cohesion: 0.08
Nodes (9): CareerPhotos, CareerQueries, {closure#11}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#5}() (+1 more)

### Community 263 - "4. Doménové služby"
Cohesion: 0.07
Nodes (15): ScoringEngine, PositionScoring, RotationEngine, 1. Analýza existujícího řešení, 2. Seznam změněných mechanik, 3. Návrh databázových migrací, 4. Seznam ovlivněných souborů, 5. Technický plán (+7 more)

### Community 264 - "engine"
Cohesion: 0.06
Nodes (49): {closure#1}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#19}(), {closure#20}(), {closure#21}(), {closure#22}() (+41 more)

### Community 266 - "2. Rozhodnutí (ADR)"
Cohesion: 0.22
Nodes (9): 2. Rozhodnutí (ADR), ADR-F10: Server rozhoduje, klient zobrazuje, ADR-F2: Integrita napříč DB v aplikační vrstvě, ADR-F3: Sdílená profesionální vrstva `pro_*`, ADR-F4: Peníze jako celé libry v `BIGINT`, ADR-F5: Append-only ledger, ADR-F6: Jeden klub na uživatele navždy, ADR-F7: Rotace vázaná na klub, ne na vlastnictví (+1 more)

### Community 284 - "ManagerXp"
Cohesion: 0.14
Nodes (5): {closure#66}(), ManagerLevel, {closure#1}(), ManagerXp, XpLedger

### Community 285 - ".fetchAll"
Cohesion: 0.04
Nodes (12): {closure#2}(), QualificationEngine, RankingEngine, Divisions, {closure#5}(), GameweekCatalog, PlayerMarket, Scout (+4 more)

### Community 287 - "fantasy/admin/_helpers.php"
Cohesion: 0.14
Nodes (6): {closure#3}(), fa_badge(), fa_check(), fa_json(), {closure#1}(), {closure#2}()

### Community 289 - "DartScoresFileProvider"
Cohesion: 0.14
Nodes (3): {closure#2}(), DartScoresFileProvider, {closure#31}()

### Community 290 - "DartsApiProvider"
Cohesion: 0.06
Nodes (7): DartsApiProvider, DartScoresPage, ProviderUnavailable, ResultsFileProvider, 7. Fáze 1 – Foundation (výsledek), {closure#3}(), {closure#44}()

### Community 292 - "DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost"
Cohesion: 0.14
Nodes (13): 1. Ověřená historie – BLOKUJE, 2. Výsledky syntetického modelu (3 semínka × 30 kol × 72 manažerů), 3. Návrhy změn pravidel (k rozhodnutí, NEJSOU zapnuté), 3a. Cenový index v2 (zapnuto), 4. Varianta: kapitál £88M + Major ×1,25 + rotace 4/10 (index v1, 3 semínka), 5. Zátěžový test (2 000 klubů, 3 kola, 8 souběžných procesů), 6. Bezpečnost (bod 29 zadání), 7. Tactical Five (syntetický model, 128 hráčů, 24 kol, 52 manažerů) (+5 more)

### Community 293 - "OpenAiWebSearchProvider"
Cohesion: 0.13
Nodes (8): OpenAiWebSearchProvider, Schemas, 6. Fáze 0 – Data Feasibility (výsledek), ADR-F9: GPT jen sbírá data, nikdy nerozhoduje, {closure#65}(), {closure#66}(), {closure#67}(), {closure#69}()

### Community 294 - "CareerMigrator"
Cohesion: 0.12
Nodes (9): CareerMigrator, advanceUntilType(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), AssertionFailed, {closure#3}() (+1 more)

### Community 298 - "App\Core\Database"
Cohesion: 0.02
Nodes (26): {closure#1}(), {closure#3}(), ClubService, EmblemCatalog, {closure#1}(), {closure#6}(), {closure#1}(), MatchContract (+18 more)

### Community 300 - ".notFound"
Cohesion: 0.25
Nodes (7): {closure#13}(), {closure#14}(), {closure#15}(), {closure#68}(), {closure#69}(), {closure#74}(), {closure#3}()

### Community 301 - "PlayerIntelligence"
Cohesion: 0.29
Nodes (3): {closure#7}(), {closure#9}(), PlayerIntelligence

### Community 305 - "13. Pokročilé funkce (fáze 9)"
Cohesion: 0.25
Nodes (8): 13. Pokročilé funkce (fáze 9), Divize (`Community/Divisions`), Head-to-Head (`Community/HeadToHead`), Manager XP a trofeje (`Club/ManagerXp`, `Progression/XpLedger`, `Progression/TrophyEngine`), Mise kola (`Progression/MissionEngine`), Premier League Fantasy (`Special/PremierLeagueFantasy`), Scout (`Pro/Scout`), Testy

### Community 308 - "PlayerProfileFactory"
Cohesion: 0.07
Nodes (13): {closure#2}(), CareerCalibration, {closure#1}(), CareerChronicle, {closure#4}(), CareerRules, CareerWorld, PlayerProfileFactory (+5 more)

### Community 309 - "1. Výchozí stav projektu (analýza)"
Cohesion: 0.18
Nodes (9): 3. Datový model (fáze 1), 5. API, 6. Bezpečnost, 7. Provoz, Dartiqo Career – architektura, Dartiqo, Databáze, Kariéra (Dartiqo Career) (+1 more)

### Community 314 - "DARTIQO FANTASY – architektura"
Cohesion: 0.11
Nodes (17): 10. Provoz, 12. Herní jádro, ekonomika a bodování (fáze 3–4), 14. Tactical Five, 3. ER diagram, 5. API kontrakty, 8. Rizika a otevřené otázky, 9. Roadmapa, Bodování (+9 more)

### Community 320 - ".show"
Cohesion: 0.22
Nodes (8): {closure#30}(), {closure#31}(), {closure#5}(), {closure#17}(), {closure#41}(), {closure#43}(), {closure#45}(), {closure#46}()

### Community 322 - "Career Difficulty Scaling Implementation Plan"
Cohesion: 0.29
Nodes (6): Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents, Task 3: Show real values and difficulty labels in the app

## Knowledge Gaps
- **181 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `FriendRepository`, `social/run.php`, `.query`, `fantasy/run.php`, `TournamentEngine`, `CareerQueries`, `MatchRepository`, `SeasonEngine`, `SocialMediaStorage`, `MessageAdapter`, `PdcDataImporter`, `App\Safety\Admin\TrustCenter`, `DuelService`, `engagement.php`, `SocialPeople`, `SafetyShield`, `BattleService`, `.fetchAll`, `TrustCenter`, `FriendDossier.php`, `RankedLeagues`, `SafetySettings`, `SocialChallenges`, `InvalidArgumentException`, `CareerMigrator`, `App\Core\Database`, `QualificationEngine.php`, `groups.php`, `OnlineMatchRepository`, `TeamService`, `OnlineMatchRepository`, `PlayerProfileFactory`, `PushService`, `PlayerStats`, `StrikeService`, `MessageInvites`, `SocialOpponents`, `ContentSnapshot`, `.query`, `SafetyShield.php`, `UserRepository`, `FriendDossier`, `PlayerXp`, `CareerException`, `SocialService`, `Closure`, `App\Social\SocialPeople`, `App\Safety\SafetyShield`, `App\Fantasy\Season\CategoryEngine`, `CareerException`, `MatchEngine`, `BlockService`, `TournamentEngine.php`, `CareerDiagnostics`, `RuntimeException`?**
  _High betweenness centrality (0.213) - this node is a cross-community bridge._
- **Are the 3 inferred relationships involving `Database` (e.g. with `1. Výchozí stav projektu (analýza)` and `1. Analýza existujícího projektu`) actually correct?**
  _`Database` has 3 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `Request` to `FriendRepository`, `SafetyAdminController`, `.register`, `.all`, `MatchRepository`, `SocialController.php`, `PdcDataImporter`, `.json`, `RankedLeagues`, `safety/run.php`, `InvalidArgumentException`, `.input`, `PushService`, `PageController`, `Database`, `ContentSnapshot`, `LiveMatchPayload`, `UserRepository`, `CareerException`, `App\Core\Request`, `RuntimeException`?**
  _High betweenness centrality (0.030) - this node is a cross-community bridge._
- **Are the 143 inferred relationships involving `fantasy_db()` (e.g. with `{closure#50}()` and `{closure#51}()`) actually correct?**
  _`fantasy_db()` has 143 INFERRED edges - model-reasoned connections that need verification._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.021505376344086023 - nodes in this community are weakly interconnected._
- **Why does `Application` connect `Database` to `social/run.php`, `app`, `safety/run.php`, `CareerMigrator`, `MatchRepository`, `Auth`, `App\Core\Database`, `groups.php`, `PdcDataImporter`, `SafetyShield.php`, `Request`, `PushService`, `SafetyShield`, `RuntimeException`, `TournamentHub`?**
  _High betweenness centrality (0.028) - this node is a cross-community bridge._