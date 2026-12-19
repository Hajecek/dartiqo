# Graph Report - fantasy-tour-players  (2026-12-19)

## Corpus Check
- 694 files · ~704,355 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 13 file(s) not represented in the graph (top: (none) 11, .example 1, .plist 1)

## Summary
- 8108 nodes · 23134 edges · 310 communities (143 shown, 167 thin omitted)
- Extraction: 78% EXTRACTED · 22% INFERRED · 0% AMBIGUOUS · INFERRED: 5088 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `8ba175bc`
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
- .invalid
- messages.php
- .run
- SeasonEngine
- SocialMediaStorage
- Js
- SocialController.php
- Ns
- DeterministicRandom
- FriendRepository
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
- SafetyShield
- tactical.php
- TournamentSettings
- MessageInvites
- TournamentRepository
- SocialRepository
- App\Social\Messages\MessageService
- app.js
- f
- TextNormalizer
- jn
- WatchService
- .notFound
- CreateContext
- TeamService
- DiscoveryResult
- App\Controllers\Api\TournamentController
- Zt
- PushService
- .all
- GroupService
- .now
- tn
- rs
- PageController
- MatchInsights
- PlayerStats
- 4. Doménové služby
- StrikeService
- SocialService.php
- Application
- n
- App\Repositories\OnlineMatchRepository
- Comments
- CardContext
- RadarAdmin
- .transaction
- .count
- ContentSnapshot
- .input
- safety/run.php
- e
- LiveMatchPayload
- .seasonId
- DartiqoLiveProvider
- tournaments/run.php
- OpenAiWebSearchProvider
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
- MessageRepository
- fantasy-simulate.php
- App\Social\SocialPeople
- App\Core\Database
- SeasonSimulator
- fantasy/admin.php
- Auth
- App\Safety\SafetyShield
- App\Fantasy\Season\CategoryEngine
- App\Fantasy\Tactical\TacticalMarket
- Facts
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
- social_db
- SeasonSimulator.php
- intro
- En
- RuntimeException
- WikipediaParser
- TournamentCard
- fantasy-loadtest.php
- UserRepository
- player-games.php
- app-career.php
- public/dashboard.php
- App\Fantasy\Progression\MissionEngine
- TournamentHub
- .url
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
- phoneUI
- app-statistics.php
- safety/settings.php
- RuntimeException
- App\Safety\Admin\TrustCenter
- career.js
- keywords.php
- e2e-api.php
- b
- applyHit
- ResultsFileProvider
- announce-local.sh
- board.js
- SafetyAdminController
- OnlineMatchRepository
- .sendToGroup
- App\Fantasy\Progression\TrophyEngine
- ok
- App\Core\Request
- data.php
- CareerException
- MatchEngine
- BlockService
- RankingEngine
- admin/tournament.php
- AvatarStorage
- fantasy/admin/sources.php
- app
- security.php
- helpers.php
- CareerQueries.php
- App\Fantasy\Scoring\ScoringEngine
- same
- 2. Rozhodnutí (ADR)
- .scanVideo
- Career Difficulty Scaling Implementation Plan
- CareerQueries
- Notifier
- fantasy/admin/_helpers.php
- .isSelectable
- DartScoresFileProvider
- DartScoresPage
- .present
- DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost
- .notifications
- .run
- App\Fantasy\Fantasy
- FakeCommunity
- DartiqoCommunity
- Router
- 13. Pokročilé funkce (fáze 9)
- PlayerProfileFactory
- DARTIQO FANTASY – architektura
- matrix.php
- .show
- schedule.php
- SyntheticDataset.php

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
- `ADR‑6: Referenční data PDC vs. herní svět` --references--> `SeasonEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/SeasonEngine.php
- `ADR‑3: Migrace jen pro kariérní DB` --references--> `CareerMigrator`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Support/CareerMigrator.php
- `5. API` --references--> `CareerEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/CareerEngine.php
- `Workflow` --references--> `DecisionEngine`  [INFERRED]
  docs/SAFETY_SHIELD.md → app/Safety/Decision/DecisionEngine.php
- `Herní kolo` --references--> `PastSeasonImporter`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Data/PastSeasonImporter.php

## Import Cycles
- None detected.

## Communities (310 total, 167 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (123): {closure#10}(), {closure#101}(), {closure#103}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#11}(), {closure#110}() (+115 more)

### Community 2 - "Database"
Cohesion: 0.08
Nodes (6): DartiqoStatsReader, Database, {closure#2}(), {closure#3}(), OpenAiTranscriber, RateLimiter

### Community 3 - ".requireUser"
Cohesion: 0.05
Nodes (9): {closure#5}(), {closure#6}(), {closure#7}(), {closure#9}(), SafetyController, SocialGroupsController, SocialMessagesController, SocialWatchController (+1 more)

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - "fantasy/run.php"
Cohesion: 0.05
Nodes (79): FixtureProvider, {closure#28}(), {closure#1}(), {closure#11}(), {closure#2}(), AssertionFailed, {closure#10}(), {closure#100}() (+71 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.05
Nodes (8): CareerChronicle, CareerRules, FinanceEngine, {closure#1}(), SeasonCloser, TournamentEngine, TournamentStages, WorldGenerator

### Community 7 - ".invalid"
Cohesion: 0.05
Nodes (11): {closure#3}(), {closure#3}(), DataAdmin, {closure#4}(), {closure#6}(), {closure#8}(), {closure#9}(), GameAdmin (+3 more)

### Community 8 - "messages.php"
Cohesion: 0.03
Nodes (52): ContentRejectedException, {closure#10}(), {closure#14}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}() (+44 more)

### Community 10 - "SeasonEngine"
Cohesion: 0.05
Nodes (13): {closure#4}(), {closure#1}(), {closure#3}(), {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine (+5 more)

### Community 11 - "SocialMediaStorage"
Cohesion: 0.04
Nodes (34): SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, SocialQuotaExceeded, StoryCleaner, StoryRepository, StoryService, {closure#11}() (+26 more)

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

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - ".insert"
Cohesion: 0.03
Nodes (27): JobQueue, {closure#1}(), {closure#3}(), {closure#6}(), {closure#7}(), {closure#8}(), DataProvider, DataValidator (+19 more)

### Community 20 - "MessageService"
Cohesion: 0.06
Nodes (12): {closure#6}(), MessageService, {closure#10}(), {closure#19}(), {closure#15}(), {closure#48}(), {closure#63}(), {closure#64}() (+4 more)

### Community 21 - "FantasySettings"
Cohesion: 0.08
Nodes (6): BudgetExceeded, UsageMeter, FantasySettings, {closure#1}(), {closure#7}(), PriceEngine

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
Nodes (6): {closure#1}(), {closure#27}(), {closure#28}(), {closure#36}(), {closure#37}(), {closure#38}()

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - ".json"
Cohesion: 0.12
Nodes (7): ApiController, DeviceController, LiveMatchController, MatchController, OnlineMatchController, RankedController, 1. Analýza existujícího projektu

### Community 30 - "SocialPayload"
Cohesion: 0.06
Nodes (6): SocialPayload, PollType, QuizType, {closure#35}(), {closure#49}(), {closure#54}()

### Community 31 - "TrustCenter"
Cohesion: 0.14
Nodes (3): {closure#4}(), TrustCenter, {closure#36}()

### Community 32 - "SocialChallenges"
Cohesion: 0.09
Nodes (7): ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, {closure#188}(), {closure#189}(), {closure#190}()

### Community 33 - "RankedLeagues"
Cohesion: 0.10
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.08
Nodes (6): {closure#1}(), DecisionEngine, SafetySettings, {closure#3}(), Severity, SpamGuard

### Community 35 - "SafetyShield"
Cohesion: 0.07
Nodes (25): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+17 more)

### Community 36 - "tactical.php"
Cohesion: 0.07
Nodes (18): TacticalAdmin, {closure#10}(), {closure#12}(), {closure#13}(), {closure#20}(), {closure#21}(), {closure#24}(), {closure#25}() (+10 more)

### Community 37 - "TournamentSettings"
Cohesion: 0.03
Nodes (17): Cache, Extractor, OpenAiClient, ProviderRegistry, ApifyProvider, FacebookDiscoveryProvider, ManualImportProvider, OpenAIWebSearchProvider (+9 more)

### Community 39 - "TournamentRepository"
Cohesion: 0.07
Nodes (9): Distance, Deduplicator, ImportContext, {closure#1}(), ImportPipeline, VerificationEngine, {closure#1}(), Text (+1 more)

### Community 40 - "SocialRepository"
Cohesion: 0.05
Nodes (12): SocialRepository, {closure#18}(), {closure#19}(), {closure#20}(), {closure#209}(), {closure#42}(), {closure#48}(), {closure#51}() (+4 more)

### Community 41 - "App\Social\Messages\MessageService"
Cohesion: 0.08
Nodes (9): {closure#4}(), {closure#1}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}(), {closure#3}(), {closure#4}() (+1 more)

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - "f"
Cohesion: 0.14
Nodes (73): fantasy_db(), {closure#15}(), adv_missions(), adv_trophies(), adv_xp(), {closure#1}(), {closure#12}(), {closure#14}() (+65 more)

### Community 44 - "TextNormalizer"
Cohesion: 0.18
Nodes (3): ProfanityFilter, TextNormalizer, Filtr výrazů (Smart Profanity Filter)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 46 - "WatchService"
Cohesion: 0.11
Nodes (3): WatchMatchCard, WatchProviders, WatchService

### Community 47 - ".notFound"
Cohesion: 0.22
Nodes (7): {closure#13}(), {closure#14}(), {closure#15}(), {closure#66}(), {closure#68}(), {closure#69}(), {closure#74}()

### Community 48 - "CreateContext"
Cohesion: 0.03
Nodes (19): AbstractType, AchievementType, ChallengeType, CreateContext, DuelType, FantasyType, FindOpponentType, MatchType (+11 more)

### Community 49 - "TeamService"
Cohesion: 0.05
Nodes (22): {closure#12}(), {closure#50}(), {closure#2}(), {closure#3}(), GameweekCatalog, {closure#9}(), {closure#1}(), PlayerMarket (+14 more)

### Community 50 - "DiscoveryResult"
Cohesion: 0.07
Nodes (9): DiscoveryResult, {closure#1}(), HtmlText, CalendarImportProvider, SourceProvider, {closure#1}(), WebsiteImportProvider, SafeHttp (+1 more)

### Community 52 - "App\Controllers\Api\TournamentController"
Cohesion: 0.06
Nodes (30): {closure#10}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#19}(), {closure#20}(), {closure#21}() (+22 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.11
Nodes (4): {closure#37}(), FcmTokenRepository, FriendNotifier, PushService

### Community 55 - ".all"
Cohesion: 0.07
Nodes (29): NewsArticleWriter, CareerJson, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}() (+21 more)

### Community 56 - "GroupService"
Cohesion: 0.09
Nodes (4): {closure#1}(), {closure#5}(), {closure#6}(), GroupService

### Community 57 - ".now"
Cohesion: 0.06
Nodes (7): JobRunner, {closure#2}(), {closure#6}(), JobScheduler, DataOrchestrator, ScopedProvider, SourceRegistry

### Community 58 - "tn"
Cohesion: 0.11
Nodes (6): at(), nn(), on(), sn, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (12): ct(), ge(), gs(), ls, ms(), ps(), rs, _s() (+4 more)

### Community 62 - "PlayerStats"
Cohesion: 0.13
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 63 - "4. Doménové služby"
Cohesion: 0.06
Nodes (16): ConflictResolver, DartConnectApiProvider, DataCache, OpenAiResponsesClient, SecretStore, 11. Datové zdroje a automatický engine (fáze 2), 4. Doménové služby, Administrace `/app/admin/fantasy` (+8 more)

### Community 64 - "StrikeService"
Cohesion: 0.17
Nodes (3): AuditLog, RestrictedException, StrikeService

### Community 65 - "SocialService.php"
Cohesion: 0.05
Nodes (5): {closure#12}(), {closure#4}(), {closure#5}(), {closure#9}(), SocialPostTypes

### Community 67 - "n"
Cohesion: 0.10
Nodes (19): a(), aa(), afterDatasetsUpdate(), Di(), Do(), g(), _i(), ko (+11 more)

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.16
Nodes (10): {closure#10}(), {closure#11}(), {closure#12}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+2 more)

### Community 69 - "Comments"
Cohesion: 0.11
Nodes (5): {closure#22}(), RateLimitedException, SafetyException, Comments, RateLimit

### Community 71 - "RadarAdmin"
Cohesion: 0.07
Nodes (8): {closure#3}(), TournamentAdminController, {closure#4}(), RadarAdmin, {closure#2}(), {closure#50}(), {closure#51}(), {closure#52}()

### Community 72 - ".transaction"
Cohesion: 0.05
Nodes (22): {closure#3}(), GameweekReadiness, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#3}(), {closure#4}() (+14 more)

### Community 73 - ".count"
Cohesion: 0.03
Nodes (24): {closure#6}(), {closure#8}(), {closure#7}(), SimulationReport, {closure#2}(), {closure#5}(), {closure#8}(), {closure#9}() (+16 more)

### Community 74 - "ContentSnapshot"
Cohesion: 0.03
Nodes (13): AvatarAdapter, BioAdapter, CommentAdapter, ContentAdapter, MessageAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter (+5 more)

### Community 75 - ".input"
Cohesion: 0.12
Nodes (28): {closure#1}(), {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+20 more)

### Community 76 - "safety/run.php"
Cohesion: 0.05
Nodes (25): SettingsEditor, check(), {closure#1}(), {closure#24}(), {closure#25}(), {closure#26}(), {closure#37}(), {closure#38}() (+17 more)

### Community 77 - "e"
Cohesion: 0.08
Nodes (23): e(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#1}() (+15 more)

### Community 79 - ".seasonId"
Cohesion: 0.14
Nodes (19): {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#28}(), {closure#30}(), {closure#51}(), {closure#56}() (+11 more)

### Community 80 - "DartiqoLiveProvider"
Cohesion: 0.09
Nodes (4): DartiqoLiveProvider, UnconfiguredProProvider, WatchProvider, {closure#1}()

### Community 81 - "tournaments/run.php"
Cohesion: 0.11
Nodes (42): Engagement, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#18}() (+34 more)

### Community 82 - "OpenAiWebSearchProvider"
Cohesion: 0.13
Nodes (8): OpenAiWebSearchProvider, Schemas, 6. Fáze 0 – Data Feasibility (výsledek), ADR-F9: GPT jen sbírá data, nikdy nerozhoduje, {closure#65}(), {closure#66}(), {closure#67}(), {closure#69}()

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 84 - "BattleCard"
Cohesion: 0.12
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 88 - "SocialService"
Cohesion: 0.06
Nodes (20): SocialNotFound, {closure#28}(), SocialService, {closure#157}(), {closure#158}(), {closure#159}(), {closure#161}(), {closure#179}() (+12 more)

### Community 90 - ".edit"
Cohesion: 0.07
Nodes (21): SocialText, {closure#10}(), {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}() (+13 more)

### Community 92 - "renderRegister"
Cohesion: 0.18
Nodes (18): api(), appPage(), avatarMarkup(), bindAvatar(), load(), bindCommon(), bindTraining(), cropPhoto() (+10 more)

### Community 93 - "package.json"
Cohesion: 0.14
Nodes (15): fs, postcss, tw, devDependencies, postcss@8.5.23, tailwindcss@4.2.1, @tailwindcss/postcss@4.2.1, name (+7 more)

### Community 94 - ".query"
Cohesion: 0.07
Nodes (17): ProDataImporter, PremierLeagueFantasy, {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), {closure#10}(), {closure#11}() (+9 more)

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
Nodes (52): {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}(), {closure#20}(), {closure#23}() (+44 more)

### Community 99 - "MessageRepository"
Cohesion: 0.07
Nodes (6): {closure#2}(), MessageRepository, {closure#7}(), SocialPush, {closure#59}(), {closure#62}()

### Community 100 - "fantasy-simulate.php"
Cohesion: 0.10
Nodes (3): SimulationCommunity, {closure#2}(), {closure#4}()

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.06
Nodes (5): {closure#1}(), {closure#2}(), MessageCards, {closure#1}(), {closure#1}()

### Community 102 - "App\Core\Database"
Cohesion: 0.03
Nodes (23): {closure#1}(), {closure#3}(), ClubService, {closure#2}(), {closure#3}(), MatchContract, Ledger, {closure#1}() (+15 more)

### Community 104 - "fantasy/admin.php"
Cohesion: 0.15
Nodes (28): audits(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#16}() (+20 more)

### Community 106 - "App\Safety\SafetyShield"
Cohesion: 0.06
Nodes (17): ModerationProvider, OpenAiModeration, ProviderRejected, ProviderUnavailable, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Nasazení do produkce (+9 more)

### Community 109 - "Facts"
Cohesion: 0.08
Nodes (11): {closure#26}(), {closure#28}(), ForbiddenException, Claims, {closure#1}(), Submissions, Facts, {closure#14}() (+3 more)

### Community 113 - "battles.php"
Cohesion: 0.03
Nodes (12): {closure#4}(), CheckoutCard, {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#20}(), {closure#13}() (+4 more)

### Community 114 - "TurnajeOrgProvider"
Cohesion: 0.06
Nodes (3): CsoTerminovkaProvider, ListingProvider, TurnajeOrgProvider

### Community 115 - "FantasyController.php"
Cohesion: 0.11
Nodes (40): {closure#1}(), {closure#10}(), {closure#11}(), {closure#2}(), {closure#20}(), {closure#21}(), {closure#22}(), {closure#23}() (+32 more)

### Community 117 - "AbstractCard"
Cohesion: 0.10
Nodes (3): AbstractCard, MatchResultCard, SystemEventCard

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 120 - "social_db"
Cohesion: 0.13
Nodes (19): {closure#10}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+11 more)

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

### Community 126 - "TournamentCard"
Cohesion: 0.13
Nodes (4): TournamentCard, TournamentType, TournamentShare, {closure#47}()

### Community 128 - "UserRepository"
Cohesion: 0.05
Nodes (11): AuthController, PeopleController, AuthController, FriendController, GameController, LiveController, ProfileController, TournamentPublicController (+3 more)

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 134 - "TournamentHub"
Cohesion: 0.09
Nodes (5): tournaments_db(), Geocoder, JobRunner, Audit, TournamentHub

### Community 135 - ".url"
Cohesion: 0.17
Nodes (3): HeadToHead, {closure#13}(), {closure#4}()

### Community 136 - "LeagueService"
Cohesion: 0.06
Nodes (10): {closure#1}(), ClubProfiles, Community, {closure#1}(), {closure#8}(), LeagueService, NotificationService, NotificationSweep (+2 more)

### Community 137 - "MatchRepository"
Cohesion: 0.06
Nodes (5): {closure#1}(), {closure#3}(), MatchRepository, MatchStats, {closure#177}()

### Community 139 - "tournaments/admin/_helpers.php"
Cohesion: 0.14
Nodes (12): {closure#1}(), fa_form(), fa_reason(), tr_ago(), tr_btn(), tr_date(), tr_form(), tr_here() (+4 more)

### Community 140 - "ClubLogos"
Cohesion: 0.16
Nodes (3): ClubLogos, LogoModeration, ShieldLogoModeration

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 143 - "PdcDataImporter"
Cohesion: 0.08
Nodes (9): PdcCatalogAdapter, {closure#1}(), {closure#4}(), PdcDataImporter, CareerDiagnostics, 5a. Data a simulační hodnoty, ADR‑2: Integrita mezi databázemi v aplikační vrstvě, {closure#58}() (+1 more)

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

### Community 234 - ".sendToGroup"
Cohesion: 0.11
Nodes (4): MessageCard, MessageRules, {closure#11}(), {closure#45}()

### Community 235 - "App\Fantasy\Progression\TrophyEngine"
Cohesion: 0.05
Nodes (7): ManagerLevel, {closure#1}(), ManagerXp, Divisions, MissionEngine, TrophyEngine, XpLedger

### Community 236 - "ok"
Cohesion: 0.31
Nodes (12): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+4 more)

### Community 238 - "data.php"
Cohesion: 0.33
Nodes (3): {closure#1}(), {closure#4}(), tr_link()

### Community 239 - "CareerException"
Cohesion: 0.04
Nodes (29): CareerEngine, {closure#1}(), {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}() (+21 more)

### Community 240 - "MatchEngine"
Cohesion: 0.06
Nodes (19): MatchEngine, OnlineX01, 1. Výchozí stav projektu (analýza), 3. Datový model (fáze 1), 5. API, 7. Provoz, Dartiqo Career – architektura, Dartiqo Career – roadmapa (+11 more)

### Community 242 - "RankingEngine"
Cohesion: 0.09
Nodes (4): {closure#2}(), {closure#3}(), QualificationEngine, RankingEngine

### Community 259 - "app"
Cohesion: 0.34
Nodes (3): FantasyAdminController, app(), tsc_here()

### Community 260 - "security.php"
Cohesion: 0.13
Nodes (5): {closure#10}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#6}()

### Community 261 - "helpers.php"
Cohesion: 0.38
Nodes (5): asset(), auth(), bot_photo(), load_env_file(), url()

### Community 262 - "CareerQueries.php"
Cohesion: 0.13
Nodes (4): {closure#11}(), {closure#5}(), {closure#6}(), {closure#8}()

### Community 263 - "App\Fantasy\Scoring\ScoringEngine"
Cohesion: 0.06
Nodes (19): {closure#1}(), {closure#2}(), {closure#4}(), {closure#6}(), ScoringEngine, Positions, PositionScoring, 1. Analýza existujícího řešení (+11 more)

### Community 264 - "same"
Cohesion: 0.04
Nodes (114): CareerMigrator, career_db(), advanceUntilType(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}() (+106 more)

### Community 266 - "2. Rozhodnutí (ADR)"
Cohesion: 0.20
Nodes (9): 2. Rozhodnutí (ADR), ADR-F1: Oddělená DB `dartiqo_fantasy`, ADR-F2: Integrita napříč DB v aplikační vrstvě, ADR-F3: Sdílená profesionální vrstva `pro_*`, ADR-F4: Peníze jako celé libry v `BIGINT`, ADR-F5: Append-only ledger, ADR-F6: Jeden klub na uživatele navždy, ADR-F7: Rotace vázaná na klub, ne na vlastnictví (+1 more)

### Community 270 - ".scanVideo"
Cohesion: 0.18
Nodes (4): ExternalTools, ImageInspector, Ocr, VideoInspector

### Community 284 - "Career Difficulty Scaling Implementation Plan"
Cohesion: 0.29
Nodes (6): Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents, Task 3: Show real values and difficulty labels in the app

### Community 285 - "CareerQueries"
Cohesion: 0.15
Nodes (5): CareerPhotos, CareerQueries, {closure#7}(), {closure#5}(), {closure#3}()

### Community 287 - "fantasy/admin/_helpers.php"
Cohesion: 0.14
Nodes (6): {closure#3}(), fa_badge(), fa_check(), fa_json(), {closure#1}(), {closure#2}()

### Community 289 - "DartScoresFileProvider"
Cohesion: 0.14
Nodes (3): {closure#2}(), DartScoresFileProvider, {closure#31}()

### Community 290 - "DartScoresPage"
Cohesion: 0.14
Nodes (4): DartScoresPage, 7. Fáze 1 – Foundation (výsledek), {closure#3}(), {closure#44}()

### Community 292 - "DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost"
Cohesion: 0.14
Nodes (13): 1. Ověřená historie – BLOKUJE, 2. Výsledky syntetického modelu (3 semínka × 30 kol × 72 manažerů), 3. Návrhy změn pravidel (k rozhodnutí, NEJSOU zapnuté), 3a. Cenový index v2 (zapnuto), 4. Varianta: kapitál £88M + Major ×1,25 + rotace 4/10 (index v1, 3 semínka), 5. Zátěžový test (2 000 klubů, 3 kola, 8 souběžných procesů), 6. Bezpečnost (bod 29 zadání), 7. Tactical Five (syntetický model, 128 hráčů, 24 kol, 52 manažerů) (+5 more)

### Community 293 - ".notifications"
Cohesion: 0.40
Nodes (4): {closure#45}(), {closure#46}(), {closure#47}(), {closure#48}()

### Community 298 - "App\Fantasy\Fantasy"
Cohesion: 0.02
Nodes (26): {closure#1}(), {closure#6}(), {closure#1}(), PastSeasonImporter, {closure#1}(), {closure#2}(), {closure#4}(), {closure#7}() (+18 more)

### Community 305 - "13. Pokročilé funkce (fáze 9)"
Cohesion: 0.25
Nodes (8): 13. Pokročilé funkce (fáze 9), Divize (`Community/Divisions`), Head-to-Head (`Community/HeadToHead`), Manager XP a trofeje (`Club/ManagerXp`, `Progression/XpLedger`, `Progression/TrophyEngine`), Mise kola (`Progression/MissionEngine`), Premier League Fantasy (`Special/PremierLeagueFantasy`), Scout (`Pro/Scout`), Testy

### Community 308 - "PlayerProfileFactory"
Cohesion: 0.13
Nodes (6): {closure#2}(), CareerCalibration, {closure#1}(), PlayerProfileFactory, WorldSeeder, {closure#5}()

### Community 314 - "DARTIQO FANTASY – architektura"
Cohesion: 0.12
Nodes (16): 10. Provoz, 12. Herní jádro, ekonomika a bodování (fáze 3–4), 3. ER diagram, 5. API kontrakty, 8. Rizika a otevřené otázky, 9. Roadmapa, Bodování, DARTIQO FANTASY – architektura (+8 more)

### Community 320 - ".show"
Cohesion: 0.22
Nodes (8): {closure#30}(), {closure#31}(), {closure#5}(), {closure#17}(), {closure#41}(), {closure#43}(), {closure#45}(), {closure#46}()

### Community 322 - "schedule.php"
Cohesion: 0.50
Nodes (3): {closure#1}(), {closure#2}(), {closure#3}()

## Knowledge Gaps
- **167 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `UserRepository`, `AvatarStorage`, `social/run.php`, `.requireUser`, `CareerQueries.php`, `TournamentEngine`, `messages.php`, `same`, `SeasonEngine`, `2. Rozhodnutí (ADR)`, `MatchRepository`, `DateTimeImmutable`, `SocialMediaStorage`, `PdcDataImporter`, `FriendRepository`, `.insert`, `App\Safety\Admin\TrustCenter`, `DuelService`, `engagement.php`, `SocialPeople`, `BattleService`, `CareerQueries`, `.json`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `SafetyShield`, `MessageInvites`, `SocialRepository`, `App\Fantasy\Fantasy`, `SafetyAdminController`, `DartiqoCommunity`, `OnlineMatchRepository`, `f`, `TeamService`, `PlayerProfileFactory`, `PushService`, `.all`, `GroupService`, `PlayerStats`, `StrikeService`, `Application`, `App\Repositories\OnlineMatchRepository`, `.transaction`, `ContentSnapshot`, `safety/run.php`, `FriendDossier`, `PlayerXp`, `TournamentEngine.php`, `Closure`, `.query`, `fantasy-simulate.php`, `App\Social\SocialPeople`, `App\Core\Database`, `App\Safety\SafetyShield`, `CareerException`, `MatchEngine`, `BlockService`, `RankingEngine`, `RuntimeException`?**
  _High betweenness centrality (0.157) - this node is a cross-community bridge._
- **Are the 3 inferred relationships involving `Database` (e.g. with `1. Výchozí stav projektu (analýza)` and `1. Analýza existujícího projektu`) actually correct?**
  _`Database` has 3 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `Request` to `UserRepository`, `AvatarStorage`, `.requireUser`, `.run`, `MatchRepository`, `SocialController.php`, `PdcDataImporter`, `FriendRepository`, `.json`, `RankedLeagues`, `SafetyShield`, `SafetyAdminController`, `Router`, `PushService`, `.all`, `PageController`, `Application`, `.input`, `PlayerXp`, `Closure`, `App\Core\Request`, `CareerException`, `RuntimeException`?**
  _High betweenness centrality (0.034) - this node is a cross-community bridge._
- **Are the 138 inferred relationships involving `fantasy_db()` (e.g. with `{closure#50}()` and `{closure#51}()`) actually correct?**
  _`fantasy_db()` has 138 INFERRED edges - model-reasoned connections that need verification._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.02014274385408406 - nodes in this community are weakly interconnected._
- **Why does `career_db()` connect `same` to `app`, `helpers.php`, `App\Core\Database`, `SocialController.php`, `PdcDataImporter`, `CareerException`, `.all`?**
  _High betweenness centrality (0.027) - this node is a cross-community bridge._