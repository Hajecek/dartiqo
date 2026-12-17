# Graph Report - fantasy-phase1  (2026-12-17)

## Corpus Check
- 602 files · ~528,984 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 13 file(s) not represented in the graph (top: (none) 11, .example 1, .plist 1)

## Summary
- 6987 nodes · 19864 edges · 278 communities (137 shown, 141 thin omitted)
- Extraction: 79% EXTRACTED · 21% INFERRED · 0% AMBIGUOUS · INFERRED: 4074 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `1c7e34ff`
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
- InvalidArgumentException
- NotificationService
- DuelService
- engagement.php
- SocialPeople
- Request
- BattleService
- no
- .notFound
- FantasySettings
- TrustCenter
- SocialChallenges
- RankedLeagues
- SafetySettings
- 4. Moduly (`app/Career`)
- n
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
- .fetch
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
- seed_world
- SocialService.php
- Application
- career/dashboard.php
- App\Repositories\OnlineMatchRepository
- .json
- CardContext
- RadarAdmin
- Database
- safety/run.php
- ContentSnapshot
- Eo
- SafetyException
- e
- LiveMatchPayload
- NewsArticleWriter
- WatchService
- tournaments/run.php
- SecretStore
- bn
- .present
- FriendDossier
- PlayerXp
- f
- SocialService
- Closure
- .render
- DataValidator
- renderRegister
- package.json
- .now
- url
- checkout.js
- ui.php
- community.php
- .sendToGroup
- same
- App\Social\SocialPeople
- .input
- .lobbyOpponent
- .users
- SeasonEngine
- App\Safety\SafetyShield
- .social
- BattleView
- MatchEngine
- b
- Cs
- OpenAiWebSearchProvider
- CareerMigrator
- TurnajeOrgProvider
- FantasyController.php
- PdcDatasetValidator
- PresentContext
- ranked-ui.php
- 4. Moduly (`app/Career`)
- MessageRepository
- CareerStateReader
- intro
- En
- MomentRepository
- App\Safety\Admin\TrustCenter
- MessageInvites
- Router
- UserRepository
- player-games.php
- app-career.php
- public/dashboard.php
- SocialPayload
- app
- groups.php
- .get
- SocialMediaStorage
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
- .edit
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
- SafetyAdminController
- watch.php
- App\Fantasy\Data\MatchContract
- App\Core\Request
- data.php
- CareerException
- AchievementType
- QuizType
- TournamentEngine.php
- admin/tournament.php
- CareerQueries
- fantasy/admin/sources.php
- StoryLayers.php
- TournamentHub
- .query
- .fetchAll
- MomentType
- ChallengeType
- FindOpponentType
- PlayerProfileFactory
- ThisOrThatType
- FakeCommunity
- FantasyType
- schedule.php

## God Nodes (most connected - your core abstractions)
1. `Database` - 280 edges
2. `Request` - 240 edges
3. `MessageService` - 103 edges
4. `uuid()` - 98 edges
5. `OnlineMatchRepository` - 97 edges
6. `MessageRepository` - 87 edges
7. `f()` - 82 edges
8. `SocialPeople` - 81 edges
9. `SafetyShield` - 79 edges
10. `SocialService` - 78 edges

## Surprising Connections (you probably didn't know these)
- `Herní kolo` --references--> `GameweekReadiness`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Data/GameweekReadiness.php
- `ADR‑3: Migrace jen pro kariérní DB` --references--> `CareerMigrator`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Support/CareerMigrator.php
- `5. API` --references--> `CareerEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/CareerEngine.php
- `Workflow` --references--> `DecisionEngine`  [INFERRED]
  docs/SAFETY_SHIELD.md → app/Safety/Decision/DecisionEngine.php
- `ADR‑6: Referenční data PDC vs. herní svět` --references--> `SeasonEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/SeasonEngine.php

## Import Cycles
- None detected.

## Communities (278 total, 141 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (100): {closure#10}(), {closure#101}(), {closure#103}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#11}(), {closure#110}() (+92 more)

### Community 2 - "OnlineMatchRepository"
Cohesion: 0.11
Nodes (3): {closure#2}(), {closure#3}(), OnlineMatchRepository

### Community 3 - ".requireUser"
Cohesion: 0.05
Nodes (7): SocialController, SocialMessagesController, {closure#1}(), {closure#2}(), {closure#3}(), SocialWatchController, TournamentController

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - "fantasy/run.php"
Cohesion: 0.04
Nodes (16): 6. Fáze 0 – Data Feasibility (výsledek), {closure#31}(), {closure#32}(), {closure#38}(), {closure#59}(), {closure#64}(), {closure#65}(), {closure#66}() (+8 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.07
Nodes (4): FinanceEngine, {closure#1}(), TournamentEngine, TournamentStages

### Community 7 - "DataAdmin"
Cohesion: 0.15
Nodes (4): {closure#3}(), DataAdmin, {closure#103}(), {closure#104}()

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (50): {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#24}(), {closure#25}(), {closure#29}() (+42 more)

### Community 9 - ".all"
Cohesion: 0.07
Nodes (28): CareerJson, CareerController, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}() (+20 more)

### Community 10 - ".instance"
Cohesion: 0.07
Nodes (20): {closure#1}(), {closure#5}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#8}(), {closure#9}() (+12 more)

### Community 11 - "SocialMediaStorage"
Cohesion: 0.05
Nodes (27): SocialQuotaExceeded, StoryRepository, StoryService, {closure#14}(), {closure#16}(), {closure#17}(), {closure#3}(), {closure#32}() (+19 more)

### Community 12 - "Js"
Cohesion: 0.07
Nodes (4): Ae(), d(), Js, Xs()

### Community 13 - "SocialController.php"
Cohesion: 0.07
Nodes (52): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+44 more)

### Community 14 - "Ns"
Cohesion: 0.07
Nodes (10): As(), Bn(), _calculateBarValuePixels(), Ls(), Ns, g(), Rs(), rt() (+2 more)

### Community 15 - "DeterministicRandom"
Cohesion: 0.09
Nodes (6): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, {closure#1}()

### Community 16 - "FriendRepository"
Cohesion: 0.09
Nodes (4): FriendController, FriendController, TournamentPublicController, FriendRepository

### Community 17 - "GroupService"
Cohesion: 0.11
Nodes (4): {closure#1}(), {closure#5}(), {closure#6}(), GroupService

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - "AbstractCard"
Cohesion: 0.10
Nodes (3): AbstractCard, MatchResultCard, SystemEventCard

### Community 20 - "MessageService"
Cohesion: 0.06
Nodes (13): {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), MessageService, {closure#10}(), {closure#19}() (+5 more)

### Community 21 - "InvalidArgumentException"
Cohesion: 0.05
Nodes (4): OnlinePresence, OnlineX01, {closure#2}(), {closure#1}()

### Community 22 - "NotificationService"
Cohesion: 0.05
Nodes (9): {closure#1}(), ClubProfiles, Community, DartiqoCommunity, NotificationService, {closure#1}(), {closure#6}(), NotificationSweep (+1 more)

### Community 23 - "DuelService"
Cohesion: 0.11
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.09
Nodes (20): SocialNotifications, SocialPeople, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}(), {closure#240}() (+12 more)

### Community 26 - "Request"
Cohesion: 0.06
Nodes (10): LiveMatchController, MatchController, GameController, LiveController, PageController, Request, View, {closure#1}() (+2 more)

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - ".notFound"
Cohesion: 0.10
Nodes (4): {closure#3}(), LeagueService, ShareCards, FantasyException

### Community 30 - "FantasySettings"
Cohesion: 0.07
Nodes (5): DataCache, GameweekReadiness, OpenAiResponsesClient, UsageMeter, FantasySettings

### Community 32 - "SocialChallenges"
Cohesion: 0.09
Nodes (7): ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, {closure#188}(), {closure#189}(), {closure#190}()

### Community 33 - "RankedLeagues"
Cohesion: 0.10
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.07
Nodes (6): AuditLog, {closure#1}(), DecisionEngine, SafetySettings, Severity, SpamGuard

### Community 35 - "4. Moduly (`app/Career`)"
Cohesion: 0.07
Nodes (27): CalendarEngine, 1. Výchozí stav projektu (analýza), 2. Rozhodnutí (ADR), 3. Datový model (fáze 1), 4. Moduly (`app/Career`), 5. API, 6. Bezpečnost, 7. Provoz (+19 more)

### Community 36 - "n"
Cohesion: 0.10
Nodes (19): a(), aa(), afterDatasetsUpdate(), Di(), Do(), g(), _i(), ko (+11 more)

### Community 37 - "TournamentSettings"
Cohesion: 0.04
Nodes (13): BudgetExceeded, OpenAiClient, ProviderRegistry, ApifyProvider, ManualImportProvider, PosterVisionProvider, Provider, SerpAPIProvider (+5 more)

### Community 38 - "App\Core\Database"
Cohesion: 0.03
Nodes (20): BudgetExceeded, ProviderUnavailable, {closure#2}(), {closure#3}(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#8}() (+12 more)

### Community 39 - "TournamentRepository"
Cohesion: 0.08
Nodes (7): Distance, Deduplicator, {closure#1}(), ImportPipeline, VerificationEngine, Text, TournamentRepository

### Community 40 - "SafetyShield"
Cohesion: 0.09
Nodes (8): {closure#1}(), ReportService, SafetyMaintenance, SafetyShield, RateLimiter, {closure#27}(), {closure#28}(), {closure#29}()

### Community 41 - "App\Social\Messages\MessageService"
Cohesion: 0.08
Nodes (10): {closure#1}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}() (+2 more)

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - "f"
Cohesion: 0.23
Nodes (33): fantasy_db(), {closure#17}(), {closure#26}(), {closure#33}(), {closure#37}(), {closure#38}(), notes(), {closure#10}() (+25 more)

### Community 44 - "TextNormalizer"
Cohesion: 0.09
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 46 - "WatchService"
Cohesion: 0.11
Nodes (3): WatchMatchCard, WatchProviders, WatchService

### Community 47 - ".time"
Cohesion: 0.07
Nodes (9): {closure#14}(), {closure#1}(), Notifier, Submissions, Facts, {closure#2}(), {closure#14}(), {closure#15}() (+1 more)

### Community 48 - "CreateContext"
Cohesion: 0.08
Nodes (6): AbstractType, CreateContext, DuelType, PhotoType, PostType, {closure#234}()

### Community 49 - ".fetch"
Cohesion: 0.04
Nodes (26): {closure#1}(), {closure#2}(), {closure#3}(), ClubService, ManagerLevel, {closure#1}(), {closure#5}(), Ledger (+18 more)

### Community 50 - "DiscoveryResult"
Cohesion: 0.04
Nodes (15): Cache, DiscoveryResult, Extractor, {closure#1}(), HtmlText, CalendarImportProvider, FacebookDiscoveryProvider, OpenAIWebSearchProvider (+7 more)

### Community 52 - "TournamentController.php"
Cohesion: 0.05
Nodes (33): {closure#10}(), {closure#11}(), {closure#13}(), {closure#15}(), {closure#20}(), {closure#21}(), {closure#22}(), {closure#23}() (+25 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.12
Nodes (4): {closure#37}(), FcmTokenRepository, FriendNotifier, PushService

### Community 55 - "engine"
Cohesion: 0.10
Nodes (27): advanceUntilType(), {closure#12}(), {closure#22}(), {closure#23}(), {closure#24}(), {closure#25}(), {closure#26}(), {closure#27}() (+19 more)

### Community 56 - "RankingEngine"
Cohesion: 0.10
Nodes (5): {closure#2}(), {closure#3}(), QualificationEngine, RankingEngine, Fáze 3 – Professional World ✅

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
Nodes (11): {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#23}(), {closure#26}(), {closure#27}() (+3 more)

### Community 62 - "PlayerStats"
Cohesion: 0.13
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 64 - "seed_world"
Cohesion: 0.16
Nodes (28): FixtureProvider, {closure#102}(), {closure#44}(), {closure#45}(), {closure#46}(), {closure#47}(), {closure#48}(), {closure#49}() (+20 more)

### Community 65 - "SocialService.php"
Cohesion: 0.07
Nodes (3): {closure#4}(), {closure#5}(), {closure#9}()

### Community 67 - "career/dashboard.php"
Cohesion: 0.09
Nodes (3): {closure#1}(), {closure#3}(), {closure#6}()

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.21
Nodes (10): {closure#10}(), {closure#11}(), {closure#12}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+2 more)

### Community 69 - ".json"
Cohesion: 0.14
Nodes (5): ApiController, DeviceController, OnlineMatchController, RankedController, 1. Analýza existujícího projektu

### Community 71 - "RadarAdmin"
Cohesion: 0.08
Nodes (7): {closure#3}(), TournamentAdminController, {closure#4}(), RadarAdmin, {closure#50}(), {closure#51}(), {closure#52}()

### Community 72 - "Database"
Cohesion: 0.06
Nodes (8): CareerCalibration, CareerChronicle, CareerRules, CareerWorld, WorldGenerator, Database, ApiTokenRepository, {closure#3}()

### Community 73 - "safety/run.php"
Cohesion: 0.06
Nodes (23): check(), {closure#1}(), {closure#26}(), {closure#36}(), {closure#37}(), {closure#38}(), {closure#39}(), {closure#40}() (+15 more)

### Community 74 - "ContentSnapshot"
Cohesion: 0.03
Nodes (12): AvatarAdapter, BioAdapter, CommentAdapter, ContentAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter, StoryAdapter (+4 more)

### Community 75 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 76 - "SafetyException"
Cohesion: 0.15
Nodes (4): ContentRejectedException, ForbiddenException, RestrictedException, SafetyException

### Community 77 - "e"
Cohesion: 0.09
Nodes (21): e(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#1}(), tsc_chart(), tsc_csrf() (+13 more)

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (4): NewsArticleWriter, {closure#1}(), {closure#2}(), {closure#3}()

### Community 80 - "WatchService"
Cohesion: 0.08
Nodes (4): DartiqoLiveProvider, UnconfiguredProProvider, WatchProvider, {closure#1}()

### Community 81 - "tournaments/run.php"
Cohesion: 0.10
Nodes (43): Engagement, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#16}() (+35 more)

### Community 82 - "SecretStore"
Cohesion: 0.09
Nodes (11): DartConnectApiProvider, SecretStore, {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}() (+3 more)

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 87 - "f"
Cohesion: 0.13
Nodes (37): {closure#34}(), {closure#35}(), {closure#46}(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#15}(), {closure#16}() (+29 more)

### Community 88 - "SocialService"
Cohesion: 0.04
Nodes (45): SocialNotFound, {closure#28}(), SocialService, {closure#30}(), {closure#31}(), {closure#5}(), {closure#157}(), {closure#158}() (+37 more)

### Community 91 - "DataValidator"
Cohesion: 0.03
Nodes (33): JobQueue, ConflictResolver, {closure#1}(), {closure#3}(), {closure#6}(), {closure#7}(), {closure#8}(), DataOrchestrator (+25 more)

### Community 92 - "renderRegister"
Cohesion: 0.18
Nodes (18): api(), appPage(), avatarMarkup(), bindAvatar(), load(), bindCommon(), bindTraining(), cropPhoto() (+10 more)

### Community 93 - "package.json"
Cohesion: 0.14
Nodes (15): fs, postcss, tw, devDependencies, postcss@8.5.23, tailwindcss@4.2.1, @tailwindcss/postcss@4.2.1, name (+7 more)

### Community 94 - ".now"
Cohesion: 0.11
Nodes (6): JobRunner, {closure#2}(), {closure#6}(), JobScheduler, Clock, {closure#1}()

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
Cohesion: 0.08
Nodes (33): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+25 more)

### Community 100 - "same"
Cohesion: 0.11
Nodes (39): {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}() (+31 more)

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.07
Nodes (4): MessageCards, {closure#1}(), {closure#1}(), {closure#14}()

### Community 102 - ".input"
Cohesion: 0.09
Nodes (29): {closure#1}(), {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+21 more)

### Community 103 - ".lobbyOpponent"
Cohesion: 0.18
Nodes (10): {closure#224}(), {closure#225}(), {closure#226}(), {closure#227}(), {closure#228}(), {closure#229}(), {closure#230}(), {closure#231}() (+2 more)

### Community 104 - ".users"
Cohesion: 0.11
Nodes (8): {closure#35}(), {closure#186}(), {closure#187}(), {closure#34}(), {closure#52}(), {closure#53}(), {closure#54}(), {closure#95}()

### Community 105 - "SeasonEngine"
Cohesion: 0.15
Nodes (8): {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine, {closure#45}(), {closure#57}(), {closure#61}()

### Community 106 - "App\Safety\SafetyShield"
Cohesion: 0.09
Nodes (7): ModerationProvider, OpenAiModeration, ProviderRejected, ProviderUnavailable, Testy, FakeModeration, {closure#13}()

### Community 107 - ".social"
Cohesion: 0.20
Nodes (7): {closure#6}(), {closure#7}(), KeywordRepository, {closure#54}(), {closure#55}(), {closure#56}(), {closure#57}()

### Community 108 - "BattleView"
Cohesion: 0.13
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 110 - "b"
Cohesion: 0.17
Nodes (6): b(), ce(), de, he(), Qs, te()

### Community 112 - "OpenAiWebSearchProvider"
Cohesion: 0.05
Nodes (29): OpenAiWebSearchProvider, Schemas, 10. Provoz, 12. Herní jádro, ekonomika a bodování (fáze 3–4), 2. Rozhodnutí (ADR), 3. ER diagram, 5. API kontrakty, 7. Fáze 1 – Foundation (výsledek) (+21 more)

### Community 113 - "CareerMigrator"
Cohesion: 0.18
Nodes (8): CareerMigrator, {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#2}(), {closure#3}(), fresh_db()

### Community 114 - "TurnajeOrgProvider"
Cohesion: 0.06
Nodes (3): CsoTerminovkaProvider, ListingProvider, TurnajeOrgProvider

### Community 115 - "FantasyController.php"
Cohesion: 0.09
Nodes (48): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+40 more)

### Community 117 - "PresentContext"
Cohesion: 0.11
Nodes (3): PresentContext, SocialPostType, VotingType

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "4. Moduly (`app/Career`)"
Cohesion: 0.22
Nodes (3): CareerDiagnostics, {closure#30}(), {closure#62}()

### Community 120 - "MessageRepository"
Cohesion: 0.06
Nodes (7): {closure#2}(), {closure#4}(), MessageRepository, MessageRules, SocialPush, {closure#15}(), {closure#45}()

### Community 121 - "CareerStateReader"
Cohesion: 0.17
Nodes (5): {closure#1}(), CareerStateReader, {closure#1}(), SaveGameEngine, CareerAccess

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.14
Nodes (5): MomentController, MomentRepository, FileResponse, MomentPayload, MomentStorage

### Community 128 - "UserRepository"
Cohesion: 0.06
Nodes (7): AuthController, PeopleController, AuthController, ProfileController, Auth, UserRepository, ProfileService

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 133 - "app"
Cohesion: 0.27
Nodes (7): app(), asset(), auth(), bot_photo(), tournaments_db(), url(), tsc_here()

### Community 134 - "groups.php"
Cohesion: 0.04
Nodes (8): {closure#10}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}(), {closure#11}()

### Community 135 - ".get"
Cohesion: 0.12
Nodes (5): MatchType, PollType, TextType, {closure#5}(), {closure#48}()

### Community 136 - "SocialMediaStorage"
Cohesion: 0.07
Nodes (12): SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, StoryCleaner, load_env_file(), {closure#10}(), {closure#11}(), {closure#12}() (+4 more)

### Community 139 - "tournaments/admin/_helpers.php"
Cohesion: 0.15
Nodes (9): tr_ago(), tr_btn(), tr_date(), tr_form(), tr_here(), tr_hidden(), tr_stat(), tr_status() (+1 more)

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 143 - "PdcDataImporter"
Cohesion: 0.09
Nodes (8): PdcCatalogAdapter, {closure#1}(), {closure#4}(), PdcDataImporter, 5a. Data a simulační hodnoty, {closure#58}(), {closure#59}(), {closure#60}()

### Community 144 - "career_db"
Cohesion: 0.15
Nodes (25): career_db(), {closure#1}(), {closure#10}(), {closure#28}(), {closure#29}(), {closure#37}(), {closure#38}(), {closure#7}() (+17 more)

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 146 - "RadarJobs"
Cohesion: 0.12
Nodes (4): ImportContext, {closure#1}(), RadarJobs, SourceCatalog

### Community 147 - "fantasy/admin/_helpers.php"
Cohesion: 0.20
Nodes (5): fa_badge(), fa_check(), fa_form(), {closure#1}(), {closure#2}()

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 151 - ".edit"
Cohesion: 0.09
Nodes (17): SocialText, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}(), {closure#208}() (+9 more)

### Community 153 - "TournamentHub"
Cohesion: 0.09
Nodes (4): Geocoder, JobRunner, Audit, TournamentHub

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 171 - "social_db"
Cohesion: 0.25
Nodes (12): {closure#10}(), {closure#2}(), {closure#8}(), {closure#9}(), {closure#25}(), {closure#28}(), {closure#7}(), {closure#1}() (+4 more)

### Community 234 - "watch.php"
Cohesion: 0.05
Nodes (11): {closure#4}(), CheckoutCard, {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#13}(), {closure#14}() (+3 more)

### Community 236 - "App\Fantasy\Data\MatchContract"
Cohesion: 0.18
Nodes (3): {closure#1}(), MatchContract, Kontrakt dat

### Community 237 - "App\Core\Request"
Cohesion: 0.08
Nodes (6): FantasyController, {closure#6}(), {closure#7}(), {closure#9}(), SafetyController, SocialGroupsController

### Community 238 - "data.php"
Cohesion: 0.33
Nodes (3): {closure#1}(), {closure#4}(), tr_link()

### Community 239 - "CareerException"
Cohesion: 0.06
Nodes (13): CareerEngine, {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}() (+5 more)

### Community 242 - "TournamentEngine.php"
Cohesion: 0.07
Nodes (5): SeasonCloser, {closure#7}(), {closure#8}(), GameDate, {closure#9}()

### Community 257 - "CareerQueries"
Cohesion: 0.07
Nodes (10): CareerPhotos, CareerQueries, {closure#11}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+2 more)

### Community 260 - "TournamentHub"
Cohesion: 0.13
Nodes (4): TournamentCard, TournamentType, TournamentShare, {closure#47}()

### Community 261 - ".query"
Cohesion: 0.03
Nodes (29): {closure#2}(), {closure#3}(), {closure#7}(), {closure#3}(), {closure#5}(), GameweekEngine, ScoringEngine, BlockService (+21 more)

### Community 262 - ".fetchAll"
Cohesion: 0.04
Nodes (12): {closure#4}(), GameweekCatalog, PlayerMarket, {closure#1}(), PriceEngine, CategoryEngine, SocialOpponents, SocialRepository (+4 more)

### Community 266 - "PlayerProfileFactory"
Cohesion: 0.14
Nodes (11): {closure#2}(), {closure#1}(), PlayerProfileFactory, WorldSeeder, Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration (+3 more)

### Community 275 - "schedule.php"
Cohesion: 0.50
Nodes (3): {closure#1}(), {closure#2}(), {closure#3}()

## Knowledge Gaps
- **141 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `UserRepository`, `CareerQueries`, `OnlineMatchRepository`, `social/run.php`, `.query`, `TournamentEngine`, `groups.php`, `.fetchAll`, `MatchStats`, `PlayerProfileFactory`, `.instance`, `SocialMediaStorage`, `SocialMediaStorage`, `PdcDataImporter`, `FriendRepository`, `GroupService`, `InvalidArgumentException`, `DuelService`, `engagement.php`, `SocialPeople`, `Request`, `BattleService`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `4. Moduly (`app/Career`)`, `ProDataImporter`, `App\Core\Database`, `SafetyShield`, `.fetch`, `PushService`, `RankingEngine`, `PlayerStats`, `Application`, `career/dashboard.php`, `App\Repositories\OnlineMatchRepository`, `.json`, `ContentSnapshot`, `NewsArticleWriter`, `FriendDossier`, `PlayerXp`, `Closure`, `App\Social\SocialPeople`, `SeasonEngine`, `App\Safety\SafetyShield`, `.social`, `DateTimeImmutable`, `MatchEngine`, `CareerException`, `OpenAiWebSearchProvider`, `CareerMigrator`, `TournamentEngine.php`, `4. Moduly (`app/Career`)`, `CareerStateReader`, `MomentRepository`, `App\Safety\Admin\TrustCenter`, `MessageInvites`?**
  _High betweenness centrality (0.206) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `Database` (e.g. with `1. Výchozí stav projektu (analýza)` and `1. Analýza existujícího projektu`) actually correct?**
  _`Database` has 2 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `Request` to `UserRepository`, `RankedLeagues`, `Application`, `.requireUser`, `.json`, `app`, `.input`, `.all`, `.instance`, `SocialController.php`, `SafetyAdminController`, `CareerException`, `FriendRepository`, `App\Core\Request`, `InvalidArgumentException`, `MomentRepository`, `Router`?**
  _High betweenness centrality (0.041) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `MessageService` (e.g. with `{closure#24}()` and `record_challenge_match()`) actually correct?**
  _`MessageService` has 2 INFERRED edges - model-reasoned connections that need verification._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.023391812865497075 - nodes in this community are weakly interconnected._
- **Why does `CareerEngine` connect `CareerException` to `CareerQueries`, `4. Moduly (`app/Career`)`, `same`, `Database`, `.all`, `PlayerProfileFactory`, `SeasonEngine`, `engine`, `CareerStateReader`, `CareerWorldTest.php`?**
  _High betweenness centrality (0.028) - this node is a cross-community bridge._