# Graph Report - fantasy-tour-players  (2026-12-19)

## Corpus Check
- 694 files · ~703,679 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 13 file(s) not represented in the graph (top: (none) 11, .example 1, .plist 1)

## Summary
- 8096 nodes · 23109 edges · 324 communities (145 shown, 179 thin omitted)
- Extraction: 78% EXTRACTED · 22% INFERRED · 0% AMBIGUOUS · INFERRED: 5083 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `d7cbc616`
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
- Request
- SeasonEngine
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
- .json
- SocialPayload
- TrustCenter
- SocialChallenges
- RankedLeagues
- SafetySettings
- .social
- tactical.php
- TournamentSettings
- MessageInvites
- TournamentRepository
- App\Fantasy\Team\TeamService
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
- App\Controllers\Api\TournamentController
- Zt
- PushService
- .all
- .instance
- SourceRegistry
- tn
- rs
- MatchRepository
- MatchInsights
- PlayerStats
- SecretStore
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
- safety/run.php
- e
- LiveMatchPayload
- NewsArticleWriter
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
- .fetch
- url
- checkout.js
- ui.php
- community.php
- SocialPush
- 4. Moduly (`app/Career`)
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
- MessageRepository
- SeasonSimulator.php
- intro
- En
- RuntimeException
- WikipediaParser
- .now
- App\Fantasy\Support\FantasyException
- UserRepository
- player-games.php
- app-career.php
- public/dashboard.php
- DataAdmin
- TournamentHub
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
- .orchestrator
- phoneUI
- app-statistics.php
- safety/settings.php
- App\Fantasy\Data\MatchContract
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
- GameweekEngine.php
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
- .register
- CareerQueries.php
- PositionScoring
- same
- 2. Rozhodnutí (ADR)
- .scanVideo
- .run
- .fetchAll
- Notifier
- fantasy/admin/_helpers.php
- TACTICAL FIVE – podklady, stav a výsledky
- DartScoresFileProvider
- DartScoresPage
- .present
- DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost
- .update
- Provider
- .run
- App\Fantasy\Automation\JobScheduler
- App\Fantasy\Fantasy
- FakeCommunity
- DartiqoCommunity
- MatchStats
- Router
- PdcDataImporter.php
- 13. Pokročilé funkce (fáze 9)
- BattleCard
- OnlinePresence
- PlayerProfileFactory
- QualificationEngine.php
- fantasy-fetch-dartscores.php
- DARTIQO FANTASY – architektura
- 12. Herní jádro, ekonomika a bodování (fáze 3–4)
- 5. API kontrakty
- matrix.php
- .setChip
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
- `ADR-F10: Server rozhoduje, klient zobrazuje` --references--> `Clock`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Support/Clock.php
- `ADR‑7: Normalizace oproti návrhu v zadání` --references--> `CalendarEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/CalendarEngine.php
- `ADR‑6: Referenční data PDC vs. herní svět` --references--> `SeasonEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/SeasonEngine.php
- `5. API` --references--> `CareerEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/CareerEngine.php
- `Workflow` --references--> `DecisionEngine`  [INFERRED]
  docs/SAFETY_SHIELD.md → app/Safety/Decision/DecisionEngine.php

## Import Cycles
- None detected.

## Communities (324 total, 179 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (122): {closure#10}(), {closure#101}(), {closure#103}(), {closure#108}(), {closure#11}(), {closure#110}(), {closure#111}(), {closure#112}() (+114 more)

### Community 2 - "Database"
Cohesion: 0.07
Nodes (12): CareerCalibration, CareerChronicle, CareerRules, CareerWorld, SaveGameEngine, WorldGenerator, CareerAccess, Database (+4 more)

### Community 3 - ".requireUser"
Cohesion: 0.04
Nodes (10): ApiController, SocialController, SocialGroupsController, SocialMessagesController, {closure#1}(), {closure#2}(), {closure#3}(), SocialWatchController (+2 more)

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - "fantasy/run.php"
Cohesion: 0.05
Nodes (89): FixtureProvider, {closure#24}(), {closure#28}(), {closure#1}(), {closure#11}(), {closure#17}(), {closure#35}(), {closure#46}() (+81 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.08
Nodes (4): FinanceEngine, {closure#1}(), TournamentEngine, TournamentStages

### Community 8 - "messages.php"
Cohesion: 0.03
Nodes (57): {closure#10}(), {closure#14}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}() (+49 more)

### Community 9 - "Request"
Cohesion: 0.07
Nodes (4): CareerController, CareerController, PageController, Request

### Community 10 - "SeasonEngine"
Cohesion: 0.07
Nodes (11): CalendarEngine, {closure#1}(), {closure#3}(), {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine (+3 more)

### Community 11 - "SocialMediaStorage"
Cohesion: 0.04
Nodes (31): SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, SocialQuotaExceeded, StoryCleaner, StoryRepository, StoryService, CreateContext (+23 more)

### Community 12 - "Js"
Cohesion: 0.07
Nodes (4): Ae(), d(), Js, Xs()

### Community 13 - "SocialController.php"
Cohesion: 0.08
Nodes (53): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+45 more)

### Community 14 - "Ns"
Cohesion: 0.07
Nodes (10): As(), Bn(), _calculateBarValuePixels(), Ls(), Ns, g(), Rs(), rt() (+2 more)

### Community 15 - "DeterministicRandom"
Cohesion: 0.10
Nodes (7): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, {closure#1}(), {closure#3}()

### Community 16 - "FriendRepository"
Cohesion: 0.08
Nodes (4): FriendController, FriendController, FriendRepository, FriendNotifier

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - "DataValidator"
Cohesion: 0.09
Nodes (4): DataValidator, PlayerMatcher, {closure#1}(), {closure#2}()

### Community 20 - "MessageService"
Cohesion: 0.08
Nodes (9): {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), MessageService, {closure#10}(), {closure#19}() (+1 more)

### Community 21 - "FantasySettings"
Cohesion: 0.09
Nodes (5): Community, NotificationService, GameweekReadiness, UsageMeter, FantasySettings

### Community 22 - ".nowSql"
Cohesion: 0.08
Nodes (14): {closure#6}(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#2}(), {closure#3}() (+6 more)

### Community 23 - "DuelService"
Cohesion: 0.11
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.08
Nodes (19): SocialNotifications, SocialPeople, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}(), {closure#240}() (+11 more)

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - ".json"
Cohesion: 0.11
Nodes (4): AuthController, MomentController, OnlineMatchController, RankedController

### Community 30 - "SocialPayload"
Cohesion: 0.06
Nodes (7): SocialPayload, PollType, PostType, ThisOrThatType, {closure#35}(), {closure#50}(), {closure#54}()

### Community 32 - "SocialChallenges"
Cohesion: 0.10
Nodes (7): ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, {closure#188}(), {closure#189}(), {closure#190}()

### Community 33 - "RankedLeagues"
Cohesion: 0.11
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.08
Nodes (5): {closure#1}(), DecisionEngine, SafetySettings, Severity, SpamGuard

### Community 35 - ".social"
Cohesion: 0.11
Nodes (14): {closure#6}(), {closure#7}(), KeywordRepository, ReportService, {closure#27}(), {closure#28}(), {closure#29}(), {closure#54}() (+6 more)

### Community 36 - "tactical.php"
Cohesion: 0.07
Nodes (19): TacticalAdmin, {closure#10}(), {closure#12}(), {closure#13}(), {closure#20}(), {closure#21}(), {closure#24}(), {closure#25}() (+11 more)

### Community 37 - "TournamentSettings"
Cohesion: 0.04
Nodes (15): BudgetExceeded, Cache, Extractor, OpenAiClient, ProviderRegistry, ApifyProvider, FacebookDiscoveryProvider, OpenAIWebSearchProvider (+7 more)

### Community 39 - "TournamentRepository"
Cohesion: 0.05
Nodes (11): Distance, Geocoder, Deduplicator, ImportContext, {closure#1}(), ImportPipeline, VerificationEngine, {closure#1}() (+3 more)

### Community 40 - "App\Fantasy\Team\TeamService"
Cohesion: 0.07
Nodes (4): SeasonService, {closure#4}(), {closure#1}(), {closure#6}()

### Community 41 - "MessageRepository"
Cohesion: 0.06
Nodes (17): {closure#1}(), {closure#2}(), {closure#4}(), {closure#5}(), {closure#6}(), GroupService, {closure#1}(), {closure#17}() (+9 more)

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - "f"
Cohesion: 0.15
Nodes (70): fantasy_db(), {closure#15}(), adv_missions(), adv_trophies(), adv_xp(), {closure#1}(), {closure#12}(), {closure#14}() (+62 more)

### Community 44 - "TextNormalizer"
Cohesion: 0.10
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 46 - "WatchService"
Cohesion: 0.11
Nodes (3): WatchMatchCard, WatchProviders, WatchService

### Community 47 - "ClubService"
Cohesion: 0.11
Nodes (6): {closure#66}(), {closure#3}(), ClubService, ManagerLevel, ManagerXp, XpLedger

### Community 48 - "CreateContext"
Cohesion: 0.03
Nodes (16): AbstractType, AchievementType, ChallengeType, DuelType, FantasyType, FindOpponentType, MatchType, MomentType (+8 more)

### Community 49 - "TeamService"
Cohesion: 0.08
Nodes (15): {closure#3}(), {closure#5}(), {closure#6}(), PlayerPhoto, Money, Positions, {closure#11}(), TacticalMarket (+7 more)

### Community 50 - "DiscoveryResult"
Cohesion: 0.08
Nodes (9): DiscoveryResult, {closure#1}(), HtmlText, CalendarImportProvider, SourceProvider, {closure#1}(), WebsiteImportProvider, SafeHttp (+1 more)

### Community 52 - "App\Controllers\Api\TournamentController"
Cohesion: 0.04
Nodes (36): {closure#10}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#19}(), {closure#20}(), {closure#21}() (+28 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.15
Nodes (3): {closure#37}(), FcmTokenRepository, PushService

### Community 55 - ".all"
Cohesion: 0.17
Nodes (26): CareerJson, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}() (+18 more)

### Community 56 - ".instance"
Cohesion: 0.11
Nodes (17): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#8}(), {closure#9}(), ShieldLogoModeration (+9 more)

### Community 57 - "SourceRegistry"
Cohesion: 0.10
Nodes (7): DataOrchestrator, {closure#1}(), SourceRegistry, DARTIQO FANTASY – test datové proveditelnosti (Data Engine), Doporučení, Výsledky, Zjištění

### Community 58 - "tn"
Cohesion: 0.11
Nodes (6): at(), nn(), on(), sn, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (12): ct(), ge(), gs(), ls, ms(), ps(), rs, _s() (+4 more)

### Community 60 - "MatchRepository"
Cohesion: 0.13
Nodes (5): {closure#5}(), {closure#6}(), {closure#7}(), {closure#9}(), SafetyController

### Community 62 - "PlayerStats"
Cohesion: 0.13
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 63 - "SecretStore"
Cohesion: 0.10
Nodes (3): DartConnectApiProvider, SecretStore, {closure#108}()

### Community 65 - "SocialService.php"
Cohesion: 0.05
Nodes (5): {closure#12}(), {closure#4}(), {closure#5}(), {closure#9}(), SocialPostTypes

### Community 67 - "n"
Cohesion: 0.10
Nodes (19): a(), aa(), afterDatasetsUpdate(), Di(), Do(), g(), _i(), ko (+11 more)

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.12
Nodes (12): {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}() (+4 more)

### Community 69 - "App\Controllers\Api\SafetyController"
Cohesion: 0.14
Nodes (3): ContentRejectedException, RestrictedException, SafetyException

### Community 71 - "RadarAdmin"
Cohesion: 0.08
Nodes (7): {closure#3}(), TournamentAdminController, {closure#4}(), RadarAdmin, {closure#50}(), {closure#51}(), {closure#52}()

### Community 72 - ".transaction"
Cohesion: 0.07
Nodes (10): CategoryEngine, {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), SocialOpponents, {closure#34}() (+2 more)

### Community 73 - ".count"
Cohesion: 0.05
Nodes (19): SimulationReport, {closure#2}(), {closure#5}(), {closure#8}(), {closure#9}(), TacticalReport, {closure#1}(), LineupOptimizer (+11 more)

### Community 74 - "ContentSnapshot"
Cohesion: 0.04
Nodes (12): AvatarAdapter, BioAdapter, CommentAdapter, ContentAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter, StoryAdapter (+4 more)

### Community 75 - ".input"
Cohesion: 0.08
Nodes (28): DeviceController, {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+20 more)

### Community 76 - "safety/run.php"
Cohesion: 0.05
Nodes (25): SettingsEditor, {closure#1}(), check(), {closure#1}(), {closure#26}(), {closure#36}(), {closure#37}(), {closure#38}() (+17 more)

### Community 77 - "e"
Cohesion: 0.08
Nodes (23): e(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#1}() (+15 more)

### Community 79 - "NewsArticleWriter"
Cohesion: 0.14
Nodes (3): NewsArticleWriter, {closure#2}(), {closure#3}()

### Community 80 - "DartiqoLiveProvider"
Cohesion: 0.09
Nodes (4): DartiqoLiveProvider, UnconfiguredProProvider, WatchProvider, {closure#1}()

### Community 81 - "tournaments/run.php"
Cohesion: 0.09
Nodes (43): Engagement, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#16}() (+35 more)

### Community 82 - "OpenAiWebSearchProvider"
Cohesion: 0.09
Nodes (9): DataCache, OpenAiResponsesClient, OpenAiWebSearchProvider, Schemas, 6. Fáze 0 – Data Feasibility (výsledek), {closure#65}(), {closure#66}(), {closure#67}() (+1 more)

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 88 - "SocialService"
Cohesion: 0.03
Nodes (37): SocialRepository, {closure#28}(), SocialService, {closure#14}(), {closure#16}(), {closure#3}(), {closure#32}(), uuid() (+29 more)

### Community 90 - ".edit"
Cohesion: 0.09
Nodes (17): SocialText, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}(), {closure#208}() (+9 more)

### Community 92 - "renderRegister"
Cohesion: 0.18
Nodes (18): api(), appPage(), avatarMarkup(), bindAvatar(), load(), bindCommon(), bindTraining(), cropPhoto() (+10 more)

### Community 93 - "package.json"
Cohesion: 0.14
Nodes (15): fs, postcss, tw, devDependencies, postcss@8.5.23, tailwindcss@4.2.1, @tailwindcss/postcss@4.2.1, name (+7 more)

### Community 94 - ".fetch"
Cohesion: 0.04
Nodes (38): {closure#2}(), {closure#9}(), {closure#1}(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#3}() (+30 more)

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
Nodes (53): {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}(), {closure#20}(), {closure#23}() (+45 more)

### Community 100 - "4. Moduly (`app/Career`)"
Cohesion: 0.06
Nodes (25): CareerDiagnostics, CareerMigrator, 2. Rozhodnutí (ADR), 3. Datový model (fáze 1), 4. Moduly (`app/Career`), 5. API, 6. Bezpečnost, 7. Provoz (+17 more)

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.07
Nodes (3): MessageCards, {closure#1}(), {closure#1}()

### Community 102 - "App\Core\Database"
Cohesion: 0.04
Nodes (22): JobQueue, JobScheduler, FantasyDataCollector, ImportJournal, RankingImporter, ScopedProvider, SeasonCalendarImporter, Ledger (+14 more)

### Community 104 - "fantasy/admin.php"
Cohesion: 0.15
Nodes (27): audits(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#16}() (+19 more)

### Community 106 - "App\Safety\SafetyShield"
Cohesion: 0.10
Nodes (7): ModerationProvider, OpenAiModeration, ProviderRejected, ProviderUnavailable, Testy, FakeModeration, {closure#13}()

### Community 109 - "Claims"
Cohesion: 0.21
Nodes (6): {closure#28}(), ForbiddenException, Claims, {closure#14}(), {closure#15}(), {closure#17}()

### Community 112 - "DartsApiProvider"
Cohesion: 0.09
Nodes (4): DartsApiProvider, ProviderUnavailable, {closure#2}(), ResultsFileProvider

### Community 113 - "battles.php"
Cohesion: 0.05
Nodes (11): {closure#4}(), CheckoutCard, {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#13}(), {closure#14}() (+3 more)

### Community 114 - "TurnajeOrgProvider"
Cohesion: 0.06
Nodes (3): CsoTerminovkaProvider, ListingProvider, TurnajeOrgProvider

### Community 115 - "FantasyController.php"
Cohesion: 0.06
Nodes (73): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+65 more)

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
Cohesion: 0.05
Nodes (20): {closure#1}(), {closure#10}(), {closure#2}(), {closure#8}(), {closure#9}(), {closure#25}(), {closure#28}(), {closure#7}() (+12 more)

### Community 121 - "SeasonSimulator.php"
Cohesion: 0.10
Nodes (3): {closure#1}(), {closure#15}(), {closure#9}()

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "RuntimeException"
Cohesion: 0.07
Nodes (8): MomentRepository, MomentPayload, MomentStorage, {closure#31}(), {closure#10}(), {closure#66}(), {closure#67}(), {closure#68}()

### Community 125 - "WikipediaParser"
Cohesion: 0.08
Nodes (4): WikipediaParser, {closure#4}(), {closure#5}(), {closure#6}()

### Community 126 - ".now"
Cohesion: 0.07
Nodes (7): JobRunner, {closure#1}(), {closure#3}(), {closure#6}(), {closure#7}(), {closure#8}(), DataProvider

### Community 127 - "App\Fantasy\Support\FantasyException"
Cohesion: 0.03
Nodes (7): {closure#4}(), BudgetExceeded, Clock, {closure#10}(), {closure#1}(), {closure#3}(), lt_stats()

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 133 - "DataAdmin"
Cohesion: 0.14
Nodes (4): {closure#3}(), DataAdmin, {closure#110}(), {closure#111}()

### Community 134 - "TournamentHub"
Cohesion: 0.07
Nodes (7): TournamentCard, TournamentType, tournaments_db(), TournamentShare, JobRunner, TournamentHub, {closure#47}()

### Community 136 - "LeagueService"
Cohesion: 0.08
Nodes (6): {closure#3}(), {closure#8}(), ClubProfiles, LeagueService, ShareCards, FantasyException

### Community 137 - "MatchRepository"
Cohesion: 0.05
Nodes (8): LiveMatchController, MatchController, GameController, LiveController, TournamentPublicController, View, MatchRepository, {closure#177}()

### Community 139 - "tournaments/admin/_helpers.php"
Cohesion: 0.14
Nodes (12): {closure#1}(), fa_form(), fa_reason(), tr_ago(), tr_btn(), tr_date(), tr_form(), tr_here() (+4 more)

### Community 140 - "ClubLogos"
Cohesion: 0.19
Nodes (3): ClubLogos, HeadToHead, {closure#4}()

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 143 - "PdcDataImporter"
Cohesion: 0.14
Nodes (4): PdcCatalogAdapter, PdcDataImporter, 5a. Data a simulační hodnoty, {closure#58}()

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 146 - "RadarJobs"
Cohesion: 0.10
Nodes (4): QueryPlanner, RadarJobs, Regions, SourceCatalog

### Community 147 - ".orchestrator"
Cohesion: 0.18
Nodes (7): {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}()

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 151 - "App\Fantasy\Data\MatchContract"
Cohesion: 0.11
Nodes (10): ConflictResolver, {closure#1}(), MatchContract, 11. Datové zdroje a automatický engine (fáze 2), Administrace `/app/admin/fantasy`, Architektura, CRON, Kontrakt dat (+2 more)

### Community 153 - "App\Safety\Admin\TrustCenter"
Cohesion: 0.08
Nodes (3): ClubLogoAdapter, {closure#4}(), Quarantine

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 161 - "b"
Cohesion: 0.17
Nodes (6): b(), ce(), de, he(), Qs, te()

### Community 234 - "groups.php"
Cohesion: 0.06
Nodes (3): MessageCard, {closure#11}(), {closure#20}()

### Community 235 - "GameweekEngine.php"
Cohesion: 0.04
Nodes (8): {closure#1}(), {closure#7}(), {closure#8}(), {closure#12}(), {closure#7}(), {closure#13}(), {closure#7}(), Text

### Community 236 - "ok"
Cohesion: 0.31
Nodes (12): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+4 more)

### Community 238 - "data.php"
Cohesion: 0.33
Nodes (3): {closure#1}(), {closure#4}(), tr_link()

### Community 239 - "CareerException"
Cohesion: 0.06
Nodes (14): CareerEngine, {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}(), DartiqoStatsReader (+6 more)

### Community 240 - "MatchEngine"
Cohesion: 0.08
Nodes (11): {closure#3}(), MatchEngine, OnlineX01, Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`), Fáze 2 – Playable Career ✅, Fáze 3 – Professional World ✅, Fáze 4 – Career Immersion ✅ (+3 more)

### Community 242 - "RankingEngine"
Cohesion: 0.08
Nodes (8): {closure#1}(), {closure#4}(), CareerStateReader, {closure#2}(), QualificationEngine, RankingEngine, SeasonCloser, {closure#7}()

### Community 259 - "app"
Cohesion: 0.20
Nodes (8): FantasyAdminController, app(), asset(), auth(), bot_photo(), load_env_file(), url(), tsc_here()

### Community 260 - "security.php"
Cohesion: 0.13
Nodes (5): {closure#10}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#6}()

### Community 262 - "CareerQueries.php"
Cohesion: 0.12
Nodes (5): {closure#11}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}()

### Community 263 - "PositionScoring"
Cohesion: 0.11
Nodes (5): MissionEngine, ScoringEngine, PositionScoring, RotationEngine, 1. Analýza existujícího řešení

### Community 264 - "same"
Cohesion: 0.05
Nodes (108): career_db(), advanceUntilType(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}() (+100 more)

### Community 266 - "2. Rozhodnutí (ADR)"
Cohesion: 0.17
Nodes (11): 2. Rozhodnutí (ADR), ADR-F10: Server rozhoduje, klient zobrazuje, ADR-F1: Oddělená DB `dartiqo_fantasy`, ADR-F2: Integrita napříč DB v aplikační vrstvě, ADR-F3: Sdílená profesionální vrstva `pro_*`, ADR-F4: Peníze jako celé libry v `BIGINT`, ADR-F5: Append-only ledger, ADR-F6: Jeden klub na uživatele navždy (+3 more)

### Community 270 - ".scanVideo"
Cohesion: 0.15
Nodes (4): ExternalTools, ImageInspector, Ocr, VideoInspector

### Community 285 - ".fetchAll"
Cohesion: 0.06
Nodes (8): CareerPhotos, CareerQueries, {closure#5}(), Divisions, GameweekCatalog, PlayerMarket, Scout, TrophyEngine

### Community 287 - "fantasy/admin/_helpers.php"
Cohesion: 0.14
Nodes (6): {closure#3}(), fa_badge(), fa_check(), fa_json(), {closure#1}(), {closure#2}()

### Community 288 - "TACTICAL FIVE – podklady, stav a výsledky"
Cohesion: 0.18
Nodes (10): 2. Seznam změněných mechanik, 3. Návrh databázových migrací, 4. Seznam ovlivněných souborů, 5. Technický plán, 6. Analýza rizik migrace, 7. Návrh automatizovaných testů, 8. Stav po implementaci (18. 12. 2026), Co čeká (+2 more)

### Community 289 - "DartScoresFileProvider"
Cohesion: 0.15
Nodes (3): {closure#2}(), DartScoresFileProvider, {closure#31}()

### Community 292 - "DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost"
Cohesion: 0.15
Nodes (12): 1. Ověřená historie – BLOKUJE, 2. Výsledky syntetického modelu (3 semínka × 30 kol × 72 manažerů), 3. Návrhy změn pravidel (k rozhodnutí, NEJSOU zapnuté), 3a. Cenový index v2 (zapnuto), 4. Varianta: kapitál £88M + Major ×1,25 + rotace 4/10 (index v1, 3 semínka), 5. Zátěžový test (2 000 klubů, 3 kola, 8 souběžných procesů), 6. Bezpečnost (bod 29 zadání), 7. Tactical Five (syntetický model, 128 hráčů, 24 kol, 52 manažerů) (+4 more)

### Community 298 - "App\Fantasy\Fantasy"
Cohesion: 0.03
Nodes (18): LogoModeration, {closure#1}(), {closure#1}(), {closure#6}(), PastSeasonImporter, {closure#1}(), {closure#2}(), {closure#4}() (+10 more)

### Community 305 - "13. Pokročilé funkce (fáze 9)"
Cohesion: 0.25
Nodes (8): 13. Pokročilé funkce (fáze 9), Divize (`Community/Divisions`), Head-to-Head (`Community/HeadToHead`), Manager XP a trofeje (`Club/ManagerXp`, `Progression/XpLedger`, `Progression/TrophyEngine`), Mise kola (`Progression/MissionEngine`), Premier League Fantasy (`Special/PremierLeagueFantasy`), Scout (`Pro/Scout`), Testy

### Community 308 - "PlayerProfileFactory"
Cohesion: 0.15
Nodes (9): PlayerProfileFactory, WorldSeeder, Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents, Task 3: Show real values and difficulty labels in the app (+1 more)

### Community 314 - "DARTIQO FANTASY – architektura"
Cohesion: 0.33
Nodes (5): 10. Provoz, 3. ER diagram, 8. Rizika a otevřené otázky, 9. Roadmapa, DARTIQO FANTASY – architektura

### Community 315 - "12. Herní jádro, ekonomika a bodování (fáze 3–4)"
Cohesion: 0.33
Nodes (6): 12. Herní jádro, ekonomika a bodování (fáze 3–4), Bodování, Karty, Odměny, ceny, žebříčky, Rotace, Sestava a přestupy

### Community 317 - "5. API kontrakty"
Cohesion: 0.40
Nodes (5): 5. API kontrakty, Hotovo ve fázi 1, Hotovo ve fázi 9, Hotovo ve fázích 3–4, Hotovo ve fázích 5–6 (komunita)

### Community 320 - ".show"
Cohesion: 0.22
Nodes (8): {closure#30}(), {closure#31}(), {closure#5}(), {closure#17}(), {closure#41}(), {closure#43}(), {closure#45}(), {closure#46}()

### Community 322 - "schedule.php"
Cohesion: 0.50
Nodes (3): {closure#1}(), {closure#2}(), {closure#3}()

## Knowledge Gaps
- **179 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `UserRepository`, `AvatarStorage`, `social/run.php`, `.requireUser`, `CareerQueries.php`, `TournamentEngine`, `messages.php`, `MatchRepository`, `SeasonEngine`, `2. Rozhodnutí (ADR)`, `SocialMediaStorage`, `DateTimeImmutable`, `PdcDataImporter`, `FriendRepository`, `DuelService`, `engagement.php`, `App\Safety\Admin\TrustCenter`, `SafetyShield`, `BattleService`, `SocialPeople`, `.fetchAll`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `MessageInvites`, `App\Fantasy\Fantasy`, `DartiqoCommunity`, `OnlineMatchRepository`, `PdcDataImporter.php`, `PlayerProfileFactory`, `QualificationEngine.php`, `PushService`, `MatchRepository`, `MatchInsights`, `PlayerStats`, `StrikeService`, `Application`, `App\Repositories\OnlineMatchRepository`, `CardContext`, `.transaction`, `.count`, `ContentSnapshot`, `NewsArticleWriter`, `FriendDossier`, `PlayerXp`, `TournamentEngine.php`, `SocialService`, `Closure`, `.fetch`, `4. Moduly (`app/Career`)`, `App\Social\SocialPeople`, `App\Core\Database`, `App\Safety\SafetyShield`, `CareerException`, `MatchEngine`, `BlockService`, `RankingEngine`, `RuntimeException`?**
  _High betweenness centrality (0.158) - this node is a cross-community bridge._
- **Are the 3 inferred relationships involving `Database` (e.g. with `1. Výchozí stav projektu (analýza)` and `1. Analýza existujícího projektu`) actually correct?**
  _`Database` has 3 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `Application` connect `Application` to `social/run.php`, `Database`, `app`, `4. Moduly (`app/Career`)`, `.requireUser`, `TournamentHub`, `same`, `Auth`, `2. Rozhodnutí (ADR)`, `Request`, `safety/run.php`, `Router`, `PushService`, `SafetyShield`, `RuntimeException`, `MatchInsights`, `App\Fantasy\Support\FantasyException`?**
  _High betweenness centrality (0.030) - this node is a cross-community bridge._
- **Are the 138 inferred relationships involving `fantasy_db()` (e.g. with `{closure#50}()` and `{closure#51}()`) actually correct?**
  _`fantasy_db()` has 138 INFERRED edges - model-reasoned connections that need verification._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.020248480042294476 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `Request` to `UserRepository`, `AvatarStorage`, `Database`, `.requireUser`, `.register`, `MatchRepository`, `SocialController.php`, `PdcDataImporter`, `FriendRepository`, `.json`, `RankedLeagues`, `.update`, `SafetyAdminController`, `Router`, `PushService`, `.all`, `.instance`, `Application`, `.input`, `App\Core\Request`, `CareerException`, `RuntimeException`?**
  _High betweenness centrality (0.028) - this node is a cross-community bridge._