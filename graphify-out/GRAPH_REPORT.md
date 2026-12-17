# Graph Report - fantasy-phase1  (2026-12-17)

## Corpus Check
- 646 files · ~574,348 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 13 file(s) not represented in the graph (top: (none) 11, .example 1, .plist 1)

## Summary
- 7532 nodes · 21525 edges · 296 communities (138 shown, 158 thin omitted)
- Extraction: 78% EXTRACTED · 22% INFERRED · 0% AMBIGUOUS · INFERRED: 4643 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `c9de4d3a`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- chart.umd.min.js
- social/run.php
- .insert
- .requireUser
- An
- fantasy/run.php
- TournamentEngine
- GameAdmin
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
- MessageInvites
- .nowSql
- DuelService
- engagement.php
- SocialPeople
- PageController
- BattleService
- no
- .transaction
- FantasySettings
- TrustCenter
- SocialChallenges
- RankedLeagues
- SafetySettings
- CareerDiagnostics
- SourceRegistry
- TournamentSettings
- Fantasy
- TournamentRepository
- StrikeService
- App\Social\Messages\MessageService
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
- engine
- App\Fantasy\Support\FantasyException
- .health
- tn
- rs
- SocialRepository
- MatchInsights
- PlayerStats
- DuelCard
- SocialService.php
- Application
- career/dashboard.php
- App\Repositories\OnlineMatchRepository
- .json
- CardContext
- RadarAdmin
- DataValidator
- safety/run.php
- ContentSnapshot
- .input
- SafetyException
- e
- LiveMatchPayload
- NewsArticleWriter
- WatchService
- tournaments/run.php
- OpenAiWebSearchProvider
- bn
- .present
- FriendDossier
- PlayerXp
- logo.php
- SocialService
- Closure
- .edit
- 4. Doménové služby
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
- ScoringEngine
- fantasy/admin.php
- DARTIQO FANTASY – architektura
- App\Safety\SafetyShield
- n
- BattleView
- MatchEngine
- SeasonSimulator
- Cs
- SecretStore
- battles.php
- TurnajeOrgProvider
- FantasyController.php
- PdcDatasetValidator
- InvalidArgumentException
- ranked-ui.php
- ContentSnapshot
- MessageRepository
- ClubLogos
- intro
- En
- MomentRepository
- App\Safety\Admin\TrustCenter
- App\Controllers\Api\SafetyController
- Router
- UserRepository
- player-games.php
- app-career.php
- public/dashboard.php
- SocialPayload
- DataAdmin
- Auth
- ClubLogoAdapter
- .notFound
- MatchRepository
- MessageAttachments
- tournaments/admin/_helpers.php
- Eo
- career/_helpers.php
- app-nav.php
- PdcDataImporter
- SocialPush
- Obtížnost kariéry podle úrovně hráče
- RadarJobs
- fantasy/admin/_helpers.php
- phoneUI
- app-statistics.php
- safety/settings.php
- TournamentHub
- career.js
- keywords.php
- e2e-api.php
- ManagerXp
- applyHit
- ProDataImporter
- announce-local.sh
- board.js
- social_db
- b
- watch.php
- App\Fantasy\Support\Clock
- security.php
- App\Core\Request
- data.php
- CareerException
- AvatarStorage
- PriceEngine
- TournamentEngine.php
- admin/tournament.php
- .register
- fantasy/admin/sources.php
- app
- CareerQueries.php
- TrophyEngine.php
- .fetch
- CareerMigrator
- PlayerProfileFactory
- PlayerProfileFactory
- FakeCommunity
- App\Core\Database
- CareerStateReader
- .edit
- DartiqoCommunity
- FriendNotifier
- .show
- App\Fantasy\Season\CategoryEngine
- OnlinePresence
- DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost
- Text
- {closure#1}

## God Nodes (most connected - your core abstractions)
1. `Database` - 276 edges
2. `Request` - 240 edges
3. `f()` - 119 edges
4. `MessageService` - 103 edges
5. `fantasy_db()` - 103 edges
6. `uuid()` - 98 edges
7. `OnlineMatchRepository` - 97 edges
8. `same()` - 94 edges
9. `MessageRepository` - 87 edges
10. `Fantasy` - 86 edges

## Surprising Connections (you probably didn't know these)
- `7. Fáze 1 – Foundation (výsledek)` --references--> `game_open()`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → tests/fantasy/game.php
- `ADR‑7: Normalizace oproti návrhu v zadání` --references--> `CalendarEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/CalendarEngine.php
- `ADR‑6: Referenční data PDC vs. herní svět` --references--> `SeasonEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/SeasonEngine.php
- `5a. Data a simulační hodnoty` --references--> `PdcCatalogAdapter`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Import/PdcCatalogAdapter.php
- `5. API` --references--> `CareerEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/CareerEngine.php

## Import Cycles
- None detected.

## Communities (296 total, 158 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (118): {closure#10}(), {closure#101}(), {closure#103}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#11}(), {closure#110}() (+110 more)

### Community 2 - ".insert"
Cohesion: 0.08
Nodes (17): {closure#2}(), {closure#9}(), {closure#1}(), {closure#1}(), {closure#3}(), {closure#6}(), FantasyDataCollector, {closure#3}() (+9 more)

### Community 3 - ".requireUser"
Cohesion: 0.05
Nodes (9): ApiController, DeviceController, LiveMatchController, SocialController, SocialMessagesController, SocialWatchController, TournamentController, Request (+1 more)

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - "fantasy/run.php"
Cohesion: 0.06
Nodes (77): FixtureProvider, fantasy_db(), {closure#11}(), {closure#2}(), {closure#1}(), {closure#10}(), {closure#100}(), {closure#102}() (+69 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.05
Nodes (10): {closure#1}(), FinanceEngine, {closure#2}(), {closure#3}(), QualificationEngine, RankingEngine, {closure#1}(), SeasonCloser (+2 more)

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (49): ContentRejectedException, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#24}(), {closure#25}() (+41 more)

### Community 9 - ".all"
Cohesion: 0.07
Nodes (30): CareerJson, CareerViews, CareerController, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}() (+22 more)

### Community 10 - ".instance"
Cohesion: 0.07
Nodes (26): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+18 more)

### Community 11 - "SocialMediaStorage"
Cohesion: 0.03
Nodes (35): SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, SocialQuotaExceeded, StoryCleaner, StoryRepository, StoryService, CreateContext (+27 more)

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
Cohesion: 0.10
Nodes (7): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, 4. Moduly (`app/Career`), {closure#1}()

### Community 16 - "FriendRepository"
Cohesion: 0.07
Nodes (7): FriendController, PeopleController, FriendController, GameController, TournamentPublicController, View, FriendRepository

### Community 17 - ".count"
Cohesion: 0.06
Nodes (4): {closure#10}(), {closure#30}(), SimulationReport, {closure#12}()

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - "AbstractCard"
Cohesion: 0.10
Nodes (3): AbstractCard, MatchResultCard, SystemEventCard

### Community 20 - "MessageService"
Cohesion: 0.08
Nodes (9): {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), MessageService, {closure#10}(), {closure#19}() (+1 more)

### Community 22 - ".nowSql"
Cohesion: 0.09
Nodes (12): {closure#8}(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#8}(), {closure#3}() (+4 more)

### Community 23 - "DuelService"
Cohesion: 0.11
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.09
Nodes (19): SocialNotifications, SocialPeople, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}(), {closure#240}() (+11 more)

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - ".transaction"
Cohesion: 0.07
Nodes (10): {closure#3}(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), SocialOpponents, {closure#33}() (+2 more)

### Community 30 - "FantasySettings"
Cohesion: 0.10
Nodes (7): {closure#1}(), Community, NotificationService, GameweekReadiness, UsageMeter, FantasySettings, Herní kolo

### Community 31 - "TrustCenter"
Cohesion: 0.10
Nodes (3): SafetyAdminController, TrustCenter, {closure#36}()

### Community 32 - "SocialChallenges"
Cohesion: 0.10
Nodes (7): ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, {closure#188}(), {closure#189}(), {closure#190}()

### Community 33 - "RankedLeagues"
Cohesion: 0.11
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.06
Nodes (10): AuditLog, {closure#1}(), DecisionEngine, ImageInspector, Ocr, SafetySettings, SafetyShield, Severity (+2 more)

### Community 35 - "CareerDiagnostics"
Cohesion: 0.06
Nodes (27): CareerDiagnostics, 1. Výchozí stav projektu (analýza), 2. Rozhodnutí (ADR), 3. Datový model (fáze 1), 5. API, 5a. Data a simulační hodnoty, 7. Provoz, ADR‑1: Oddělená databáze `dartiqo_carreer` (+19 more)

### Community 37 - "TournamentSettings"
Cohesion: 0.04
Nodes (13): OpenAiClient, ProviderRegistry, ApifyProvider, FacebookDiscoveryProvider, ManualImportProvider, OpenAIWebSearchProvider, PosterVisionProvider, Provider (+5 more)

### Community 38 - "Fantasy"
Cohesion: 0.05
Nodes (10): LogoModeration, {closure#9}(), Fantasy, SimulationCommunity, SimulationDatabase, {closure#1}(), {closure#3}(), lt_stats() (+2 more)

### Community 39 - "TournamentRepository"
Cohesion: 0.13
Nodes (4): {closure#1}(), ImportPipeline, VerificationEngine, TournamentRepository

### Community 41 - "App\Social\Messages\MessageService"
Cohesion: 0.06
Nodes (16): {closure#1}(), {closure#2}(), {closure#4}(), {closure#5}(), {closure#6}(), GroupService, {closure#1}(), {closure#17}() (+8 more)

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - "f"
Cohesion: 0.18
Nodes (49): {closure#15}(), {closure#24}(), adv_missions(), adv_trophies(), adv_xp(), {closure#1}(), {closure#14}(), {closure#22}() (+41 more)

### Community 44 - "TextNormalizer"
Cohesion: 0.10
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 46 - "WatchService"
Cohesion: 0.11
Nodes (3): WatchMatchCard, WatchProviders, WatchService

### Community 47 - ".fetchAll"
Cohesion: 0.07
Nodes (6): Divisions, NotificationSweep, GameweekCatalog, PlayerMarket, TrophyEngine, Notifier

### Community 48 - "CreateContext"
Cohesion: 0.03
Nodes (17): AbstractType, AchievementType, ChallengeType, DuelType, FantasyType, FindOpponentType, MatchType, MomentType (+9 more)

### Community 49 - "TeamService"
Cohesion: 0.17
Nodes (6): {closure#3}(), {closure#4}(), {closure#1}(), {closure#5}(), {closure#6}(), TeamService

### Community 50 - "DiscoveryResult"
Cohesion: 0.06
Nodes (13): Cache, DiscoveryResult, Extractor, {closure#1}(), HtmlText, CalendarImportProvider, RSSImportProvider, SourceProvider (+5 more)

### Community 52 - "TournamentController.php"
Cohesion: 0.05
Nodes (34): {closure#10}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#20}(), {closure#21}(), {closure#22}() (+26 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.15
Nodes (3): {closure#37}(), FcmTokenRepository, PushService

### Community 55 - "engine"
Cohesion: 0.04
Nodes (46): {closure#12}(), {closure#13}(), {closure#14}(), {closure#20}(), {closure#22}(), {closure#23}(), {closure#24}(), {closure#25}() (+38 more)

### Community 56 - "App\Fantasy\Support\FantasyException"
Cohesion: 0.05
Nodes (5): {closure#4}(), {closure#1}(), {closure#6}(), {closure#6}(), {closure#3}()

### Community 58 - "tn"
Cohesion: 0.11
Nodes (6): at(), nn(), on(), sn, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (12): ct(), ge(), gs(), ls, ms(), ps(), rs, _s() (+4 more)

### Community 60 - "SocialRepository"
Cohesion: 0.05
Nodes (12): SocialRepository, {closure#18}(), {closure#19}(), {closure#20}(), {closure#209}(), {closure#42}(), {closure#48}(), {closure#51}() (+4 more)

### Community 62 - "PlayerStats"
Cohesion: 0.13
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 65 - "SocialService.php"
Cohesion: 0.05
Nodes (5): {closure#12}(), {closure#31}(), {closure#5}(), {closure#9}(), SocialPostTypes

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.08
Nodes (14): {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}() (+6 more)

### Community 69 - ".json"
Cohesion: 0.14
Nodes (3): AuthController, OnlineMatchController, RankedController

### Community 71 - "RadarAdmin"
Cohesion: 0.07
Nodes (8): {closure#3}(), TournamentAdminController, {closure#4}(), RadarAdmin, {closure#2}(), {closure#50}(), {closure#51}(), {closure#52}()

### Community 72 - "DataValidator"
Cohesion: 0.11
Nodes (6): DataValidator, PlayerMatcher, DARTIQO FANTASY – test datové proveditelnosti (Data Engine), Doporučení, Výsledky, Zjištění

### Community 73 - "safety/run.php"
Cohesion: 0.06
Nodes (27): SettingsEditor, check(), {closure#26}(), {closure#27}(), {closure#28}(), {closure#37}(), {closure#38}(), {closure#39}() (+19 more)

### Community 74 - "ContentSnapshot"
Cohesion: 0.06
Nodes (8): AvatarAdapter, BioAdapter, ContentAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter, StoryAdapter, Co se kontroluje

### Community 75 - ".input"
Cohesion: 0.09
Nodes (32): {closure#1}(), {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+24 more)

### Community 76 - "SafetyException"
Cohesion: 0.10
Nodes (5): RateLimitedException, RestrictedException, SafetyException, {closure#1}(), RateLimiter

### Community 77 - "e"
Cohesion: 0.08
Nodes (23): e(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#1}() (+15 more)

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (3): NewsArticleWriter, {closure#2}(), {closure#3}()

### Community 80 - "WatchService"
Cohesion: 0.08
Nodes (4): DartiqoLiveProvider, UnconfiguredProProvider, WatchProvider, {closure#1}()

### Community 81 - "tournaments/run.php"
Cohesion: 0.09
Nodes (43): Engagement, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#16}() (+35 more)

### Community 82 - "OpenAiWebSearchProvider"
Cohesion: 0.08
Nodes (10): DataCache, OpenAiResponsesClient, OpenAiWebSearchProvider, Schemas, 6. Fáze 0 – Data Feasibility (výsledek), ADR-F9: GPT jen sbírá data, nikdy nerozhoduje, {closure#64}(), {closure#65}() (+2 more)

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 87 - "logo.php"
Cohesion: 0.31
Nodes (12): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+4 more)

### Community 88 - "SocialService"
Cohesion: 0.05
Nodes (29): {closure#28}(), SocialService, {closure#14}(), {closure#16}(), {closure#3}(), {closure#32}(), uuid(), {closure#157}() (+21 more)

### Community 90 - ".edit"
Cohesion: 0.09
Nodes (17): SocialText, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}(), {closure#208}() (+9 more)

### Community 91 - "4. Doménové služby"
Cohesion: 0.09
Nodes (11): {closure#1}(), {closure#3}(), {closure#6}(), {closure#7}(), {closure#8}(), DataOrchestrator, DataProvider, ImportJournal (+3 more)

### Community 92 - "renderRegister"
Cohesion: 0.18
Nodes (18): api(), appPage(), avatarMarkup(), bindAvatar(), load(), bindCommon(), bindTraining(), cropPhoto() (+10 more)

### Community 93 - "package.json"
Cohesion: 0.14
Nodes (15): fs, postcss, tw, devDependencies, postcss@8.5.23, tailwindcss@4.2.1, @tailwindcss/postcss@4.2.1, name (+7 more)

### Community 94 - ".query"
Cohesion: 0.04
Nodes (15): JobRunner, BlockService, {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), {closure#10}(), {closure#11}() (+7 more)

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
Nodes (50): {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}(), {closure#20}(), {closure#23}() (+42 more)

### Community 100 - "same"
Cohesion: 0.12
Nodes (60): career_db(), advanceUntilType(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#15}(), {closure#16}(), {closure#17}() (+52 more)

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.07
Nodes (4): {closure#1}(), MessageCards, {closure#1}(), {closure#1}()

### Community 102 - "App\Fantasy\Data\FantasyDataCollector"
Cohesion: 0.07
Nodes (10): BudgetExceeded, ProviderUnavailable, {closure#2}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}() (+2 more)

### Community 103 - "ScoringEngine"
Cohesion: 0.07
Nodes (3): {closure#7}(), Scout, ScoringEngine

### Community 104 - "fantasy/admin.php"
Cohesion: 0.15
Nodes (27): audits(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#16}() (+19 more)

### Community 105 - "DARTIQO FANTASY – architektura"
Cohesion: 0.06
Nodes (31): ConflictResolver, 10. Provoz, 11. Datové zdroje a automatický engine (fáze 2), 12. Herní jádro, ekonomika a bodování (fáze 3–4), 2. Rozhodnutí (ADR), 3. ER diagram, 5. API kontrakty, 7. Fáze 1 – Foundation (výsledek) (+23 more)

### Community 106 - "App\Safety\SafetyShield"
Cohesion: 0.09
Nodes (8): ModerationProvider, OpenAiModeration, OpenAiTranscriber, ProviderRejected, ProviderUnavailable, Testy, FakeModeration, {closure#13}()

### Community 107 - "n"
Cohesion: 0.10
Nodes (19): a(), aa(), afterDatasetsUpdate(), Di(), Do(), g(), _i(), ko (+11 more)

### Community 108 - "BattleView"
Cohesion: 0.12
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 109 - "MatchEngine"
Cohesion: 0.09
Nodes (5): MatchEngine, OnlineX01, {closure#9}(), {closure#3}(), {closure#32}()

### Community 110 - "SeasonSimulator"
Cohesion: 0.05
Nodes (8): Dataset, ManagerStrategy, Rng, {closure#8}(), SeasonSimulator, SyntheticDataset, VerifiedHistoryDataset, {closure#4}()

### Community 112 - "SecretStore"
Cohesion: 0.10
Nodes (3): DartConnectApiProvider, SecretStore, {closure#101}()

### Community 113 - "battles.php"
Cohesion: 0.05
Nodes (11): {closure#4}(), CheckoutCard, {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#13}(), {closure#14}() (+3 more)

### Community 114 - "TurnajeOrgProvider"
Cohesion: 0.06
Nodes (3): CsoTerminovkaProvider, ListingProvider, TurnajeOrgProvider

### Community 115 - "FantasyController.php"
Cohesion: 0.07
Nodes (60): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+52 more)

### Community 117 - "InvalidArgumentException"
Cohesion: 0.06
Nodes (6): {closure#1}(), Submissions, Distance, Deduplicator, Facts, Text

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "ContentSnapshot"
Cohesion: 0.08
Nodes (3): CommentAdapter, ContentSnapshot, ModerationState

### Community 120 - "MessageRepository"
Cohesion: 0.06
Nodes (8): MessageRepository, MessageRules, {closure#7}(), {closure#15}(), {closure#45}(), {closure#63}(), {closure#72}(), {closure#73}()

### Community 121 - "ClubLogos"
Cohesion: 0.11
Nodes (4): ClubLogos, HeadToHead, {closure#2}(), PremierLeagueFantasy

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.10
Nodes (5): MomentController, MomentRepository, FileResponse, MomentPayload, MomentStorage

### Community 126 - "App\Controllers\Api\SafetyController"
Cohesion: 0.13
Nodes (5): {closure#5}(), {closure#6}(), {closure#7}(), {closure#9}(), SafetyController

### Community 128 - "UserRepository"
Cohesion: 0.11
Nodes (3): ProfileController, UserRepository, ProfileService

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 132 - "SocialPayload"
Cohesion: 0.05
Nodes (8): SocialPayload, {closure#4}(), PollType, PostType, ThisOrThatType, {closure#35}(), {closure#50}(), {closure#54}()

### Community 133 - "DataAdmin"
Cohesion: 0.13
Nodes (4): {closure#3}(), DataAdmin, {closure#103}(), {closure#104}()

### Community 136 - ".notFound"
Cohesion: 0.07
Nodes (6): {closure#3}(), {closure#6}(), ClubProfiles, LeagueService, ShareCards, FantasyException

### Community 137 - "MatchRepository"
Cohesion: 0.06
Nodes (5): MatchController, LiveController, MatchRepository, MatchStats, {closure#177}()

### Community 139 - "tournaments/admin/_helpers.php"
Cohesion: 0.14
Nodes (12): {closure#1}(), fa_form(), fa_reason(), tr_ago(), tr_btn(), tr_date(), tr_form(), tr_here() (+4 more)

### Community 140 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 143 - "PdcDataImporter"
Cohesion: 0.10
Nodes (6): PdcCatalogAdapter, {closure#1}(), {closure#4}(), PdcDataImporter, {closure#58}(), {closure#59}()

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 146 - "RadarJobs"
Cohesion: 0.10
Nodes (6): ImportContext, BudgetExceeded, {closure#1}(), RadarJobs, Regions, SourceCatalog

### Community 147 - "fantasy/admin/_helpers.php"
Cohesion: 0.14
Nodes (6): {closure#3}(), fa_badge(), fa_check(), fa_json(), {closure#1}(), {closure#2}()

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 153 - "TournamentHub"
Cohesion: 0.07
Nodes (9): TournamentCard, tournaments_db(), TournamentShare, Geocoder, JobRunner, Audit, RateLimit, TournamentHub (+1 more)

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 161 - "ManagerXp"
Cohesion: 0.17
Nodes (5): {closure#53}(), ManagerLevel, {closure#1}(), ManagerXp, XpLedger

### Community 171 - "social_db"
Cohesion: 0.28
Nodes (11): {closure#10}(), {closure#2}(), {closure#8}(), {closure#9}(), {closure#25}(), {closure#28}(), {closure#7}(), {closure#1}() (+3 more)

### Community 173 - "b"
Cohesion: 0.17
Nodes (6): b(), ce(), de, he(), Qs, te()

### Community 234 - "watch.php"
Cohesion: 0.04
Nodes (9): {closure#10}(), {closure#14}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}() (+1 more)

### Community 235 - "App\Fantasy\Support\Clock"
Cohesion: 0.06
Nodes (4): {closure#7}(), {closure#1}(), Clock, ADR-F10: Server rozhoduje, klient zobrazuje

### Community 236 - "security.php"
Cohesion: 0.12
Nodes (8): AssertionFailed, {closure#10}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), sec_parallel()

### Community 238 - "data.php"
Cohesion: 0.33
Nodes (3): {closure#1}(), {closure#4}(), tr_link()

### Community 239 - "CareerException"
Cohesion: 0.05
Nodes (12): CareerEngine, {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}(), CalendarEngine (+4 more)

### Community 242 - "TournamentEngine.php"
Cohesion: 0.05
Nodes (14): {closure#4}(), {closure#1}(), {closure#3}(), {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine (+6 more)

### Community 259 - "app"
Cohesion: 0.22
Nodes (8): FantasyAdminController, app(), asset(), auth(), bot_photo(), load_env_file(), url(), tsc_here()

### Community 260 - "CareerQueries.php"
Cohesion: 0.15
Nodes (3): {closure#11}(), {closure#5}(), {closure#6}()

### Community 262 - ".fetch"
Cohesion: 0.08
Nodes (9): CareerPhotos, CareerQueries, {closure#7}(), {closure#8}(), {closure#5}(), {closure#3}(), MessageAdapter, ReporterScoped (+1 more)

### Community 263 - "CareerMigrator"
Cohesion: 0.24
Nodes (6): CareerMigrator, {closure#2}(), {closure#3}(), {closure#5}(), {closure#2}(), {closure#3}()

### Community 264 - "PlayerProfileFactory"
Cohesion: 0.15
Nodes (9): PlayerProfileFactory, WorldSeeder, Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents, Task 3: Show real values and difficulty labels in the app (+1 more)

### Community 266 - "PlayerProfileFactory"
Cohesion: 0.09
Nodes (10): CareerCalibration, CareerChronicle, CareerRules, CareerWorld, SaveGameEngine, WorldGenerator, CareerAccess, Database (+2 more)

### Community 284 - "App\Core\Database"
Cohesion: 0.03
Nodes (27): JobQueue, {closure#2}(), {closure#6}(), JobScheduler, ClubService, {closure#1}(), MatchContract, Ledger (+19 more)

### Community 286 - ".edit"
Cohesion: 0.27
Nodes (4): ForbiddenException, {closure#14}(), {closure#15}(), {closure#17}()

### Community 289 - ".show"
Cohesion: 0.22
Nodes (8): {closure#30}(), {closure#31}(), {closure#5}(), {closure#17}(), {closure#41}(), {closure#43}(), {closure#45}(), {closure#46}()

### Community 290 - "App\Fantasy\Season\CategoryEngine"
Cohesion: 0.11
Nodes (4): {closure#1}(), CategoryEngine, Money, {closure#6}()

### Community 292 - "DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost"
Cohesion: 0.22
Nodes (8): 1. Ověřená historie – BLOKUJE, 2. Výsledky syntetického modelu (3 semínka × 30 kol × 72 manažerů), 3. Návrhy změn pravidel (k rozhodnutí, NEJSOU zapnuté), 3a. Cenový index v2 (zapnuto), 4. Varianta: kapitál £88M + Major ×1,25 + rotace 4/10 (index v1, 3 semínka), 5. Zátěžový test (2 000 klubů, 3 kola, 8 souběžných procesů), 6. Bezpečnost (bod 29 zadání), DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost

## Knowledge Gaps
- **158 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `PlayerProfileFactory` to `UserRepository`, `social/run.php`, `.insert`, `.requireUser`, `CareerQueries.php`, `.fetch`, `TournamentEngine`, `PlayerProfileFactory`, `CareerMigrator`, `MatchRepository`, `SocialMediaStorage`, `PdcDataImporter`, `FriendRepository`, `MessageInvites`, `DuelService`, `engagement.php`, `SocialPeople`, `BattleService`, `App\Core\Database`, `CareerStateReader`, `.transaction`, `TrustCenter`, `FriendNotifier`, `RankedLeagues`, `SafetySettings`, `CareerDiagnostics`, `DartiqoCommunity`, `SocialChallenges`, `Fantasy`, `.fetchAll`, `PushService`, `SocialRepository`, `PlayerStats`, `Application`, `App\Repositories\OnlineMatchRepository`, `ContentSnapshot`, `SafetyException`, `NewsArticleWriter`, `WatchService`, `FriendDossier`, `PlayerXp`, `Closure`, `.query`, `community.php`, `App\Social\SocialPeople`, `watch.php`, `App\Safety\SafetyShield`, `App\Fantasy\Support\Clock`, `MatchEngine`, `CareerException`, `AvatarStorage`, `TournamentEngine.php`, `InvalidArgumentException`, `ContentSnapshot`, `MomentRepository`, `App\Safety\Admin\TrustCenter`, `App\Controllers\Api\SafetyController`?**
  _High betweenness centrality (0.162) - this node is a cross-community bridge._
- **Are the 3 inferred relationships involving `Database` (e.g. with `1. Výchozí stav projektu (analýza)` and `1. Analýza existujícího projektu`) actually correct?**
  _`Database` has 3 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `.requireUser` to `UserRepository`, `.register`, `.all`, `PlayerProfileFactory`, `MatchRepository`, `.instance`, `SocialController.php`, `FriendRepository`, `PageController`, `TrustCenter`, `RankedLeagues`, `PushService`, `Application`, `.json`, `.input`, `LiveMatchPayload`, `MatchEngine`, `App\Core\Request`, `CareerException`, `AvatarStorage`, `MomentRepository`, `Router`?**
  _High betweenness centrality (0.039) - this node is a cross-community bridge._
- **Are the 71 inferred relationships involving `f()` (e.g. with `{closure#24}()` and `{closure#9}()`) actually correct?**
  _`f()` has 71 INFERRED edges - model-reasoned connections that need verification._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.02077001013171226 - nodes in this community are weakly interconnected._
- **Why does `e()` connect `e` to `ui.php`, `Application`, `app`, `fantasy/admin/sources.php`, `app-career.php`, `public/dashboard.php`, `{closure#1}`, `tournaments/admin/_helpers.php`, `career/_helpers.php`, `data.php`, `app-nav.php`, `fantasy/admin/_helpers.php`, `admin/tournament.php`, `app-statistics.php`, `safety/settings.php`, `keywords.php`?**
  _High betweenness centrality (0.031) - this node is a cross-community bridge._