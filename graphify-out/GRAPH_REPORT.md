# Graph Report - fantasy-tour-players  (2026-12-18)

## Corpus Check
- 683 files · ~673,444 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 13 file(s) not represented in the graph (top: (none) 11, .example 1, .plist 1)

## Summary
- 8013 nodes · 22912 edges · 302 communities (143 shown, 159 thin omitted)
- Extraction: 78% EXTRACTED · 22% INFERRED · 0% AMBIGUOUS · INFERRED: 5026 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `5b75da7c`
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
- safety/run.php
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
- MessageInvites
- .nowSql
- DuelService
- engagement.php
- SocialPeople
- Request
- BattleService
- no
- .transaction
- FantasySettings
- TrustCenter
- SocialChallenges
- RankedLeagues
- SafetySettings
- 4. Moduly (`app/Career`)
- tactical.php
- TournamentSettings
- .orchestrator
- TournamentRepository
- .now
- MessageRepository
- app.js
- f
- TextNormalizer
- jn
- WatchService
- .fetch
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
- DuelCard
- ClubService
- SocialService.php
- Application
- n
- App\Repositories\OnlineMatchRepository
- App\Controllers\Api\SafetyController
- CardContext
- RadarAdmin
- 4. Doménové služby
- .count
- ContentSnapshot
- .input
- e
- LiveMatchPayload
- NewsArticleWriter
- DartiqoLiveProvider
- tournaments/run.php
- OpenAiWebSearchProvider
- bn
- .present
- FriendDossier
- PlayerXp
- TournamentEngine.php
- SocialService
- Closure
- .edit
- GroupService
- renderRegister
- package.json
- .query
- url
- checkout.js
- ui.php
- community.php
- .sendToGroup
- engine
- App\Social\SocialPeople
- Fantasy
- SeasonSimulator
- fantasy/admin.php
- DARTIQO FANTASY – architektura
- App\Safety\SafetyShield
- VerifiedHistoryDataset
- BattleView
- Facts
- SyntheticDataset
- Cs
- SecretStore
- battles.php
- TurnajeOrgProvider
- FantasyController.php
- PdcDatasetValidator
- DataValidator
- ranked-ui.php
- Eo
- MessageRepository
- CareerWorldTest.php
- intro
- En
- MomentRepository
- WikipediaParser
- SeasonCalendarImporter
- QueryPlanner
- UserRepository
- player-games.php
- app-career.php
- public/dashboard.php
- App\Fantasy\Tactical\PlayerIntelligence
- DataAdmin
- PriceEngine
- .nowSql
- App\Repositories\OnlineMatchRepository
- MessageAttachments
- tournaments/admin/_helpers.php
- ClubLogos
- career/_helpers.php
- app-nav.php
- PdcDataImporter
- InvalidArgumentException
- Obtížnost kariéry podle úrovně hráče
- RadarJobs
- fantasy/admin/_helpers.php
- phoneUI
- app-statistics.php
- safety/settings.php
- CareerMigrator
- TournamentCard
- career.js
- keywords.php
- e2e-api.php
- b
- applyHit
- ProDataImporter
- announce-local.sh
- board.js
- PositionScoring
- battles.php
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
- .notFound
- PlayerProfileFactory
- DartiqoLiveProvider
- .comment
- App\Core\Database
- CareerQueries.php
- .isSelectable
- .run
- DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost
- 13. Pokročilé funkce (fáze 9)
- App\Core\Application
- FakeCommunity
- SyntheticDataset.php
- schedule.php
- matrix.php

## God Nodes (most connected - your core abstractions)
1. `Database` - 276 edges
2. `Request` - 240 edges
3. `f()` - 134 edges
4. `fantasy_db()` - 133 edges
5. `same()` - 113 edges
6. `MessageService` - 103 edges
7. `uuid()` - 98 edges
8. `OnlineMatchRepository` - 97 edges
9. `FantasyController` - 87 edges
10. `MessageRepository` - 87 edges

## Surprising Connections (you probably didn't know these)
- `Herní kolo` --references--> `GameweekReadiness`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Data/GameweekReadiness.php
- `5. API` --references--> `CareerEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/CareerEngine.php
- `ADR‑7: Normalizace oproti návrhu v zadání` --references--> `CalendarEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/CalendarEngine.php
- `ADR‑6: Referenční data PDC vs. herní svět` --references--> `SeasonEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/SeasonEngine.php
- `Workflow` --references--> `DecisionEngine`  [INFERRED]
  docs/SAFETY_SHIELD.md → app/Safety/Decision/DecisionEngine.php

## Import Cycles
- None detected.

## Communities (302 total, 159 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (138): {closure#30}(), {closure#31}(), {closure#5}(), {closure#10}(), {closure#101}(), {closure#103}(), {closure#11}(), {closure#110}() (+130 more)

### Community 2 - "Database"
Cohesion: 0.05
Nodes (13): CareerCalibration, CareerChronicle, CareerRules, CareerWorld, DartiqoStatsReader, SaveGameEngine, WorldGenerator, CareerAccess (+5 more)

### Community 3 - ".requireUser"
Cohesion: 0.04
Nodes (11): ApiController, SocialController, SocialGroupsController, SocialMessagesController, {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}() (+3 more)

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - "fantasy/run.php"
Cohesion: 0.05
Nodes (79): FixtureProvider, {closure#1}(), {closure#11}(), {closure#35}(), {closure#2}(), AssertionFailed, {closure#1}(), {closure#10}() (+71 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.09
Nodes (4): FinanceEngine, {closure#1}(), TournamentEngine, TournamentStages

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (44): ContentRejectedException, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#24}(), {closure#25}() (+36 more)

### Community 9 - ".all"
Cohesion: 0.07
Nodes (30): CareerJson, CareerViews, CareerController, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}() (+22 more)

### Community 10 - "safety/run.php"
Cohesion: 0.03
Nodes (58): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+50 more)

### Community 11 - "SocialMediaStorage"
Cohesion: 0.03
Nodes (38): {closure#48}(), {closure#49}(), SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, SocialQuotaExceeded, StoryCleaner, StoryRepository (+30 more)

### Community 12 - "Js"
Cohesion: 0.07
Nodes (4): Ae(), d(), Js, Xs()

### Community 13 - "SocialController.php"
Cohesion: 0.07
Nodes (50): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+42 more)

### Community 14 - "Ns"
Cohesion: 0.07
Nodes (10): As(), Bn(), _calculateBarValuePixels(), Ls(), Ns, g(), Rs(), rt() (+2 more)

### Community 15 - "DeterministicRandom"
Cohesion: 0.10
Nodes (6): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, {closure#1}()

### Community 16 - "FriendRepository"
Cohesion: 0.07
Nodes (7): FriendController, PeopleController, FriendController, GameController, TournamentPublicController, View, FriendRepository

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - "AbstractCard"
Cohesion: 0.08
Nodes (4): AbstractCard, CheckoutCard, MatchResultCard, SystemEventCard

### Community 20 - "MessageService"
Cohesion: 0.06
Nodes (15): {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#6}(), MessageService, {closure#10}() (+7 more)

### Community 22 - ".nowSql"
Cohesion: 0.10
Nodes (9): GameweekReadiness, {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), GameweekEngine, LeaderboardService (+1 more)

### Community 23 - "DuelService"
Cohesion: 0.10
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.08
Nodes (20): MessageRules, SocialNotifications, SocialPeople, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}() (+12 more)

### Community 26 - "Request"
Cohesion: 0.11
Nodes (4): DeviceController, RankedController, PageController, Request

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - ".transaction"
Cohesion: 0.07
Nodes (10): CategoryEngine, {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), SocialOpponents, {closure#33}() (+2 more)

### Community 30 - "FantasySettings"
Cohesion: 0.07
Nodes (8): {closure#1}(), Community, NotificationService, {closure#1}(), {closure#6}(), NotificationSweep, UsageMeter, FantasySettings

### Community 31 - "TrustCenter"
Cohesion: 0.09
Nodes (3): {closure#4}(), TrustCenter, {closure#36}()

### Community 32 - "SocialChallenges"
Cohesion: 0.09
Nodes (7): ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, {closure#188}(), {closure#189}(), {closure#190}()

### Community 33 - "RankedLeagues"
Cohesion: 0.10
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.05
Nodes (11): AuditLog, DecisionEngine, RestrictedException, ExternalTools, ImageInspector, Ocr, VideoInspector, SafetySettings (+3 more)

### Community 35 - "4. Moduly (`app/Career`)"
Cohesion: 0.07
Nodes (22): CareerDiagnostics, 1. Výchozí stav projektu (analýza), 2. Rozhodnutí (ADR), 3. Datový model (fáze 1), 4. Moduly (`app/Career`), 5. API, 6. Bezpečnost, 7. Provoz (+14 more)

### Community 36 - "tactical.php"
Cohesion: 0.07
Nodes (22): {closure#3}(), TacticalAdmin, {closure#10}(), {closure#12}(), {closure#13}(), {closure#20}(), {closure#21}(), {closure#24}() (+14 more)

### Community 37 - "TournamentSettings"
Cohesion: 0.04
Nodes (14): Cache, OpenAiClient, ProviderRegistry, ApifyProvider, FacebookDiscoveryProvider, ManualImportProvider, OpenAIWebSearchProvider, PosterVisionProvider (+6 more)

### Community 38 - ".orchestrator"
Cohesion: 0.24
Nodes (7): {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}()

### Community 39 - "TournamentRepository"
Cohesion: 0.07
Nodes (9): Distance, Deduplicator, ImportContext, {closure#1}(), ImportPipeline, VerificationEngine, {closure#1}(), Text (+1 more)

### Community 40 - ".now"
Cohesion: 0.05
Nodes (7): JobQueue, JobRunner, {closure#2}(), {closure#6}(), JobScheduler, {closure#1}(), {closure#9}()

### Community 41 - "MessageRepository"
Cohesion: 0.05
Nodes (14): {closure#1}(), {closure#2}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#1}(), {closure#17}(), {closure#18}() (+6 more)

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

### Community 47 - ".fetch"
Cohesion: 0.04
Nodes (18): CareerPhotos, CareerQueries, {closure#7}(), {closure#8}(), {closure#5}(), {closure#3}(), ClubProfiles, Divisions (+10 more)

### Community 48 - "CreateContext"
Cohesion: 0.02
Nodes (23): SocialPayload, AbstractType, AchievementType, ChallengeType, DuelType, FantasyType, FindOpponentType, MatchType (+15 more)

### Community 49 - "TeamService"
Cohesion: 0.07
Nodes (17): {closure#3}(), {closure#5}(), {closure#7}(), {closure#1}(), PlayerPhoto, Money, Positions, {closure#11}() (+9 more)

### Community 50 - "DiscoveryResult"
Cohesion: 0.06
Nodes (11): DiscoveryResult, Extractor, {closure#1}(), HtmlText, CalendarImportProvider, RSSImportProvider, SourceProvider, {closure#1}() (+3 more)

### Community 52 - "TournamentController.php"
Cohesion: 0.07
Nodes (32): {closure#10}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#19}(), {closure#20}(), {closure#21}() (+24 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.12
Nodes (4): {closure#37}(), FcmTokenRepository, FriendNotifier, PushService

### Community 55 - "TournamentHub"
Cohesion: 0.07
Nodes (5): Notifier, Geocoder, JobRunner, Audit, TournamentHub

### Community 56 - "career_db"
Cohesion: 0.17
Nodes (43): career_db(), {closure#10}(), {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#28}(), {closure#29}() (+35 more)

### Community 57 - "SourceRegistry"
Cohesion: 0.08
Nodes (7): DataOrchestrator, {closure#1}(), SourceRegistry, DARTIQO FANTASY – test datové proveditelnosti (Data Engine), Doporučení, Výsledky, Zjištění

### Community 58 - "tn"
Cohesion: 0.11
Nodes (6): at(), nn(), on(), sn, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (12): ct(), ge(), gs(), ls, ms(), ps(), rs, _s() (+4 more)

### Community 60 - "MatchRepository"
Cohesion: 0.09
Nodes (6): LiveMatchController, MatchController, OnlineMatchController, LiveController, MatchRepository, {closure#177}()

### Community 62 - "PlayerStats"
Cohesion: 0.13
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 64 - "ClubService"
Cohesion: 0.09
Nodes (8): {closure#1}(), {closure#2}(), {closure#3}(), ClubService, ManagerLevel, {closure#1}(), ManagerXp, XpLedger

### Community 65 - "SocialService.php"
Cohesion: 0.05
Nodes (5): {closure#31}(), {closure#4}(), {closure#5}(), {closure#9}(), SocialPostTypes

### Community 66 - "Application"
Cohesion: 0.07
Nodes (3): Application, Router, ADR-F1: Oddělená DB `dartiqo_fantasy`

### Community 67 - "n"
Cohesion: 0.10
Nodes (19): a(), aa(), afterDatasetsUpdate(), Di(), Do(), g(), _i(), ko (+11 more)

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.11
Nodes (13): {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}() (+5 more)

### Community 69 - "App\Controllers\Api\SafetyController"
Cohesion: 0.10
Nodes (6): {closure#5}(), {closure#6}(), {closure#7}(), {closure#9}(), SafetyController, SafetyException

### Community 71 - "RadarAdmin"
Cohesion: 0.08
Nodes (7): {closure#3}(), TournamentAdminController, {closure#4}(), RadarAdmin, {closure#50}(), {closure#51}(), {closure#52}()

### Community 72 - "4. Doménové služby"
Cohesion: 0.06
Nodes (16): {closure#1}(), {closure#3}(), {closure#6}(), {closure#7}(), {closure#8}(), DataProvider, {closure#1}(), {closure#3}() (+8 more)

### Community 73 - ".count"
Cohesion: 0.06
Nodes (16): SimulationReport, {closure#2}(), {closure#5}(), {closure#8}(), {closure#9}(), TacticalReport, {closure#1}(), LineupOptimizer (+8 more)

### Community 74 - "ContentSnapshot"
Cohesion: 0.04
Nodes (11): BioAdapter, CommentAdapter, ContentAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter, StoryAdapter, ContentSnapshot (+3 more)

### Community 75 - ".input"
Cohesion: 0.09
Nodes (38): {closure#1}(), {closure#10}(), {closure#2}(), {closure#8}(), {closure#9}(), {closure#1}(), {closure#11}(), {closure#12}() (+30 more)

### Community 77 - "e"
Cohesion: 0.08
Nodes (23): e(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#1}() (+15 more)

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (4): NewsArticleWriter, {closure#1}(), {closure#2}(), {closure#3}()

### Community 80 - "DartiqoLiveProvider"
Cohesion: 0.11
Nodes (4): UnconfiguredProProvider, WatchProvider, WatchProviders, {closure#1}()

### Community 81 - "tournaments/run.php"
Cohesion: 0.09
Nodes (42): Engagement, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#18}() (+34 more)

### Community 82 - "OpenAiWebSearchProvider"
Cohesion: 0.06
Nodes (14): DataCache, OpenAiResponsesClient, OpenAiWebSearchProvider, Schemas, Clock, 2. Rozhodnutí (ADR), ADR-F10: Server rozhoduje, klient zobrazuje, ADR-F2: Integrita napříč DB v aplikační vrstvě (+6 more)

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 87 - "TournamentEngine.php"
Cohesion: 0.08
Nodes (4): {closure#4}(), SeasonCloser, {closure#7}(), {closure#8}()

### Community 88 - "SocialService"
Cohesion: 0.04
Nodes (19): SocialRepository, {closure#12}(), {closure#28}(), SocialService, {closure#35}(), {closure#18}(), {closure#19}(), {closure#20}() (+11 more)

### Community 90 - ".edit"
Cohesion: 0.09
Nodes (17): SocialText, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}(), {closure#208}() (+9 more)

### Community 91 - "GroupService"
Cohesion: 0.21
Nodes (3): GroupService, SocialNotFound, {closure#45}()

### Community 92 - "renderRegister"
Cohesion: 0.18
Nodes (18): api(), appPage(), avatarMarkup(), bindAvatar(), load(), bindCommon(), bindTraining(), cropPhoto() (+10 more)

### Community 93 - "package.json"
Cohesion: 0.14
Nodes (15): fs, postcss, tw, devDependencies, postcss@8.5.23, tailwindcss@4.2.1, @tailwindcss/postcss@4.2.1, name (+7 more)

### Community 94 - ".query"
Cohesion: 0.04
Nodes (25): MissionEngine, {closure#2}(), {closure#2}(), PremierLeagueFantasy, BlockService, RateLimitedException, {closure#1}(), RateLimiter (+17 more)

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
Cohesion: 0.05
Nodes (47): {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}(), {closure#20}(), {closure#23}() (+39 more)

### Community 99 - ".sendToGroup"
Cohesion: 0.14
Nodes (4): MessageCard, {closure#11}(), {closure#20}(), {closure#62}()

### Community 100 - "engine"
Cohesion: 0.07
Nodes (41): {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#19}(), {closure#20}(), {closure#21}() (+33 more)

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.06
Nodes (8): {closure#1}(), {closure#2}(), MessageCards, {closure#1}(), {closure#1}(), Comments, RateLimit, {closure#14}()

### Community 102 - "Fantasy"
Cohesion: 0.03
Nodes (17): {closure#3}(), {closure#2}(), {closure#3}(), {closure#1}(), {closure#2}(), {closure#4}(), {closure#7}(), {closure#8}() (+9 more)

### Community 104 - "fantasy/admin.php"
Cohesion: 0.15
Nodes (28): audits(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#16}() (+20 more)

### Community 105 - "DARTIQO FANTASY – architektura"
Cohesion: 0.11
Nodes (16): 10. Provoz, 3. ER diagram, 5. API kontrakty, 6. Fáze 0 – Data Feasibility (výsledek), 7. Fáze 1 – Foundation (výsledek), 8. Rizika a otevřené otázky, 9. Roadmapa, DARTIQO FANTASY – architektura (+8 more)

### Community 106 - "App\Safety\SafetyShield"
Cohesion: 0.08
Nodes (8): ModerationProvider, OpenAiModeration, OpenAiTranscriber, ProviderRejected, ProviderUnavailable, Testy, FakeModeration, {closure#13}()

### Community 107 - "VerifiedHistoryDataset"
Cohesion: 0.13
Nodes (3): VerifiedHistoryDataset, {closure#2}(), {closure#4}()

### Community 108 - "BattleView"
Cohesion: 0.13
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 109 - "Facts"
Cohesion: 0.07
Nodes (11): ForbiddenException, Claims, {closure#1}(), Preferences, Submissions, Facts, tr_date(), {closure#14}() (+3 more)

### Community 112 - "SecretStore"
Cohesion: 0.05
Nodes (6): DartConnectApiProvider, DartsApiProvider, ProviderUnavailable, ResultsFileProvider, SecretStore, {closure#107}()

### Community 113 - "battles.php"
Cohesion: 0.06
Nodes (9): {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#13}(), {closure#14}(), {closure#6}(), {closure#7}() (+1 more)

### Community 114 - "TurnajeOrgProvider"
Cohesion: 0.06
Nodes (3): CsoTerminovkaProvider, ListingProvider, TurnajeOrgProvider

### Community 115 - "FantasyController.php"
Cohesion: 0.07
Nodes (71): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+63 more)

### Community 117 - "DataValidator"
Cohesion: 0.09
Nodes (3): DataValidator, PlayerMatcher, Text

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 120 - "MessageRepository"
Cohesion: 0.07
Nodes (5): MessageRepository, SocialPush, {closure#15}(), {closure#59}(), {closure#63}()

### Community 121 - "CareerWorldTest.php"
Cohesion: 0.06
Nodes (19): {closure#10}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#17}(), {closure#18}(), {closure#19}() (+11 more)

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.13
Nodes (5): MomentController, MomentRepository, FileResponse, MomentPayload, MomentStorage

### Community 125 - "WikipediaParser"
Cohesion: 0.08
Nodes (4): WikipediaParser, {closure#4}(), {closure#5}(), {closure#6}()

### Community 126 - "SeasonCalendarImporter"
Cohesion: 0.11
Nodes (12): ConflictResolver, {closure#1}(), {closure#2}(), SeasonCalendarImporter, 11. Datové zdroje a automatický engine (fáze 2), Administrace `/app/admin/fantasy`, Architektura, CRON (+4 more)

### Community 127 - "QueryPlanner"
Cohesion: 0.10
Nodes (4): Finder, BudgetExceeded, QueryPlanner, Regions

### Community 128 - "UserRepository"
Cohesion: 0.06
Nodes (6): AuthController, AuthController, ProfileController, Auth, UserRepository, ProfileService

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 132 - "App\Fantasy\Tactical\PlayerIntelligence"
Cohesion: 0.05
Nodes (5): MatchHistory, {closure#10}(), {closure#5}(), SkillEngine, Stats

### Community 133 - "DataAdmin"
Cohesion: 0.13
Nodes (4): {closure#3}(), DataAdmin, {closure#109}(), {closure#110}()

### Community 135 - "PriceEngine"
Cohesion: 0.08
Nodes (20): {closure#1}(), PriceEngine, 12. Herní jádro, ekonomika a bodování (fáze 3–4), Bodování, Herní kolo, Karty, Odměny, ceny, žebříčky, Rotace (+12 more)

### Community 136 - ".nowSql"
Cohesion: 0.07
Nodes (7): HeadToHead, {closure#1}(), {closure#8}(), LeagueService, {closure#13}(), {closure#2}(), {closure#4}()

### Community 139 - "tournaments/admin/_helpers.php"
Cohesion: 0.15
Nodes (11): {closure#1}(), fa_form(), fa_reason(), tr_ago(), tr_btn(), tr_form(), tr_here(), tr_hidden() (+3 more)

### Community 140 - "ClubLogos"
Cohesion: 0.10
Nodes (4): ClubLogoAdapter, ClubLogos, LogoModeration, ShieldLogoModeration

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 143 - "PdcDataImporter"
Cohesion: 0.09
Nodes (7): PdcCatalogAdapter, {closure#1}(), {closure#4}(), PdcDataImporter, 5a. Data a simulační hodnoty, {closure#58}(), {closure#59}()

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 147 - "fantasy/admin/_helpers.php"
Cohesion: 0.14
Nodes (6): {closure#3}(), fa_badge(), fa_check(), fa_json(), {closure#1}(), {closure#2}()

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 151 - "CareerMigrator"
Cohesion: 0.12
Nodes (9): CareerMigrator, advanceUntilType(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), AssertionFailed, {closure#2}() (+1 more)

### Community 153 - "TournamentCard"
Cohesion: 0.13
Nodes (4): TournamentCard, TournamentType, TournamentShare, {closure#47}()

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 161 - "b"
Cohesion: 0.17
Nodes (6): b(), ce(), de, he(), Qs, te()

### Community 234 - "battles.php"
Cohesion: 0.07
Nodes (7): {closure#10}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}()

### Community 236 - "ok"
Cohesion: 0.31
Nodes (12): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+4 more)

### Community 238 - "data.php"
Cohesion: 0.33
Nodes (3): {closure#1}(), {closure#4}(), tr_link()

### Community 239 - "CareerException"
Cohesion: 0.06
Nodes (12): CareerEngine, {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}() (+4 more)

### Community 240 - "MatchEngine"
Cohesion: 0.08
Nodes (10): MatchEngine, OnlineX01, Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`), Fáze 2 – Playable Career ✅, Fáze 3 – Professional World ✅, Fáze 4 – Career Immersion ✅, Fáze 5 – Production Readiness (+2 more)

### Community 241 - "RankingEngine"
Cohesion: 0.07
Nodes (6): {closure#1}(), CareerStateReader, {closure#2}(), {closure#3}(), QualificationEngine, RankingEngine

### Community 242 - "TournamentEngine.php"
Cohesion: 0.08
Nodes (11): CalendarEngine, {closure#1}(), {closure#3}(), {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine (+3 more)

### Community 259 - "app"
Cohesion: 0.11
Nodes (9): FantasyAdminController, SafetyAdminController, app(), asset(), auth(), bot_photo(), tournaments_db(), url() (+1 more)

### Community 260 - "security.php"
Cohesion: 0.13
Nodes (5): {closure#10}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#6}()

### Community 263 - ".notFound"
Cohesion: 0.12
Nodes (8): {closure#4}(), {closure#6}(), {closure#8}(), {closure#9}(), {closure#1}(), {closure#2}(), {closure#4}(), {closure#6}()

### Community 266 - "PlayerProfileFactory"
Cohesion: 0.14
Nodes (11): {closure#2}(), {closure#1}(), PlayerProfileFactory, WorldSeeder, Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration (+3 more)

### Community 270 - ".comment"
Cohesion: 0.16
Nodes (11): {closure#14}(), {closure#16}(), {closure#3}(), {closure#32}(), uuid(), {closure#106}(), {closure#107}(), {closure#108}() (+3 more)

### Community 284 - "App\Core\Database"
Cohesion: 0.03
Nodes (14): DartiqoCommunity, {closure#1}(), MatchContract, Ledger, {closure#7}(), PositionPricing, SimulationDatabase, Audit (+6 more)

### Community 285 - "CareerQueries.php"
Cohesion: 0.15
Nodes (3): {closure#11}(), {closure#5}(), {closure#6}()

### Community 292 - "DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost"
Cohesion: 0.15
Nodes (12): 1. Ověřená historie – BLOKUJE, 2. Výsledky syntetického modelu (3 semínka × 30 kol × 72 manažerů), 3. Návrhy změn pravidel (k rozhodnutí, NEJSOU zapnuté), 3a. Cenový index v2 (zapnuto), 4. Varianta: kapitál £88M + Major ×1,25 + rotace 4/10 (index v1, 3 semínka), 5. Zátěžový test (2 000 klubů, 3 kola, 8 souběžných procesů), 7. Tactical Five (syntetický model, 128 hráčů, 24 kol, 52 manažerů), DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost (+4 more)

### Community 294 - "13. Pokročilé funkce (fáze 9)"
Cohesion: 0.25
Nodes (8): 13. Pokročilé funkce (fáze 9), Divize (`Community/Divisions`), Head-to-Head (`Community/HeadToHead`), Manager XP a trofeje (`Club/ManagerXp`, `Progression/XpLedger`, `Progression/TrophyEngine`), Mise kola (`Progression/MissionEngine`), Premier League Fantasy (`Special/PremierLeagueFantasy`), Scout (`Pro/Scout`), Testy

### Community 298 - "App\Core\Application"
Cohesion: 0.05
Nodes (5): BudgetExceeded, SimulationCommunity, {closure#1}(), {closure#3}(), lt_stats()

### Community 307 - "schedule.php"
Cohesion: 0.50
Nodes (3): {closure#1}(), {closure#2}(), {closure#3}()

## Knowledge Gaps
- **159 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `UserRepository`, `AvatarAdapter`, `social/run.php`, `.requireUser`, `TournamentEngine`, `App\Repositories\OnlineMatchRepository`, `PlayerProfileFactory`, `safety/run.php`, `SocialMediaStorage`, `PdcDataImporter`, `InvalidArgumentException`, `FriendRepository`, `MessageInvites`, `CareerMigrator`, `DuelService`, `engagement.php`, `SocialPeople`, `BattleService`, `App\Core\Database`, `.transaction`, `CareerQueries.php`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `4. Moduly (`app/Career`)`, `ProDataImporter`, `.now`, `.fetch`, `PushService`, `MatchRepository`, `PlayerStats`, `Application`, `App\Repositories\OnlineMatchRepository`, `ContentSnapshot`, `NewsArticleWriter`, `FriendDossier`, `PlayerXp`, `TournamentEngine.php`, `SocialService`, `Closure`, `.query`, `community.php`, `App\Social\SocialPeople`, `battles.php`, `App\Safety\SafetyShield`, `VerifiedHistoryDataset`, `CareerException`, `MatchEngine`, `RankingEngine`, `TournamentEngine.php`, `MomentRepository`?**
  _High betweenness centrality (0.195) - this node is a cross-community bridge._
- **Are the 3 inferred relationships involving `Database` (e.g. with `1. Výchozí stav projektu (analýza)` and `1. Analýza existujícího projektu`) actually correct?**
  _`Database` has 3 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `fantasy_db()` connect `f` to `Application`, `app`, `community.php`, `fantasy/run.php`, `tactical.php`, `fantasy/admin.php`, `.count`, `VerifiedHistoryDataset`, `ClubLogos`, `ok`, `CreateContext`, `TeamService`, `FantasyController.php`, `App\Core\Database`?**
  _High betweenness centrality (0.030) - this node is a cross-community bridge._
- **Are the 84 inferred relationships involving `f()` (e.g. with `{closure#24}()` and `{closure#9}()`) actually correct?**
  _`f()` has 84 INFERRED edges - model-reasoned connections that need verification._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.018159270085924353 - nodes in this community are weakly interconnected._
- **Why does `SafetyShield` connect `safety/run.php` to `UserRepository`, `SocialService.php`, `SafetySettings`, `tactical.php`, `App\Controllers\Api\SafetyController`, `ContentSnapshot`, `SocialMediaStorage`, `InvalidArgumentException`, `SocialService`, `App\Core\Database`, `.query`, `TrustCenter`?**
  _High betweenness centrality (0.028) - this node is a cross-community bridge._