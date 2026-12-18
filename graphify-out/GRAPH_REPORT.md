# Graph Report - tactical-five  (2026-12-18)

## Corpus Check
- 671 files · ~606,978 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 13 file(s) not represented in the graph (top: (none) 11, .example 1, .plist 1)

## Summary
- 7918 nodes · 22718 edges · 313 communities (140 shown, 173 thin omitted)
- Extraction: 78% EXTRACTED · 22% INFERRED · 0% AMBIGUOUS · INFERRED: 4992 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `d6678855`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- chart.umd.min.js
- social/run.php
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
- CareerDiagnostics
- tactical.php
- TournamentSettings
- Fantasy
- TournamentRepository
- SafetyShield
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
- NotificationService
- .scanVideo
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
- .json
- CardContext
- RadarAdmin
- DataValidator
- .count
- ContentSnapshot
- .input
- StrikeService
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
- .fetch
- url
- checkout.js
- ui.php
- community.php
- .sendToGroup
- engine
- App\Social\SocialPeople
- App\Fantasy\Support\FantasyException
- SeasonSimulator
- fantasy/admin.php
- DARTIQO FANTASY – architektura
- App\Safety\SafetyShield
- VerifiedHistoryDataset
- BattleView
- .clean
- SyntheticDataset
- Cs
- SecretStore
- battles.php
- TurnajeOrgProvider
- FantasyController.php
- PdcDatasetValidator
- .time
- ranked-ui.php
- Eo
- SocialPush
- Submissions
- intro
- En
- MomentRepository
- App\Safety\Admin\TrustCenter
- SafetyAdminController
- Router
- UserRepository
- player-games.php
- app-career.php
- public/dashboard.php
- .mean
- DataAdmin
- Auth
- PriceEngine
- .nowSql
- MatchStats
- MessageAttachments
- tournaments/admin/_helpers.php
- ClubLogos
- career/_helpers.php
- app-nav.php
- PdcDataImporter
- MatchPayload
- Obtížnost kariéry podle úrovně hráče
- RadarJobs
- fantasy/admin/_helpers.php
- phoneUI
- app-statistics.php
- safety/settings.php
- TournamentCard
- career.js
- keywords.php
- e2e-api.php
- b
- applyHit
- ProDataImporter
- announce-local.sh
- board.js
- PlayerIntelligence.php
- OnlineMatchRepository
- groups.php
- MissionEngine.php
- ok
- App\Core\Request
- data.php
- CareerException
- InvalidArgumentException
- RankingEngine
- TournamentEngine.php
- admin/tournament.php
- AvatarAdapter
- fantasy/admin/sources.php
- app
- security.php
- TrophyEngine.php
- BlockService
- RuntimeException
- 4. Moduly (`app/Career`)
- 2. Rozhodnutí (ADR)
- Schemas
- App\Core\Database
- TACTICAL FIVE – podklady, stav a výsledky
- DuelType
- DartiqoCommunity
- .run
- App\Controllers\Api\SocialWatchController
- .show
- DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost
- PdcDataImporter.php
- 13. Pokročilé funkce (fáze 9)
- FantasyType
- 12. Herní jádro, ekonomika a bodování (fáze 3–4)
- fantasy-loadtest.php
- FakeCommunity
- SyntheticDataset.php
- OnlinePresence
- DartiqoStatsReader
- schedule.php
- matrix.php

## God Nodes (most connected - your core abstractions)
1. `Database` - 276 edges
2. `Request` - 240 edges
3. `f()` - 132 edges
4. `fantasy_db()` - 132 edges
5. `same()` - 111 edges
6. `MessageService` - 103 edges
7. `uuid()` - 98 edges
8. `OnlineMatchRepository` - 97 edges
9. `FantasyController` - 87 edges
10. `MessageRepository` - 87 edges

## Surprising Connections (you probably didn't know these)
- `Herní kolo` --references--> `GameweekReadiness`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Data/GameweekReadiness.php
- `7. Fáze 1 – Foundation (výsledek)` --references--> `game_open()`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → tests/fantasy/game.php
- `ADR-F10: Server rozhoduje, klient zobrazuje` --references--> `Clock`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Support/Clock.php
- `5. API` --references--> `CareerEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/CareerEngine.php
- `ADR‑7: Normalizace oproti návrhu v zadání` --references--> `CalendarEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/CalendarEngine.php

## Import Cycles
- None detected.

## Communities (313 total, 173 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (126): {closure#10}(), {closure#101}(), {closure#103}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#11}(), {closure#110}() (+118 more)

### Community 3 - ".requireUser"
Cohesion: 0.05
Nodes (3): SocialController, SocialMessagesController, TournamentController

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - "fantasy/run.php"
Cohesion: 0.06
Nodes (72): FixtureProvider, {closure#35}(), {closure#2}(), AssertionFailed, {closure#10}(), {closure#100}(), {closure#102}(), {closure#11}() (+64 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.07
Nodes (5): CareerRules, FinanceEngine, {closure#1}(), TournamentEngine, TournamentStages

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (52): ContentRejectedException, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#24}(), {closure#25}() (+44 more)

### Community 9 - ".all"
Cohesion: 0.07
Nodes (28): CareerJson, CareerController, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}() (+20 more)

### Community 10 - "safety/run.php"
Cohesion: 0.04
Nodes (47): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+39 more)

### Community 11 - "SocialMediaStorage"
Cohesion: 0.03
Nodes (38): SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, SocialQuotaExceeded, StoryCleaner, StoryRepository, StoryService, {closure#10}() (+30 more)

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
Cohesion: 0.07
Nodes (8): DartAI, MatchEngine, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, {closure#1}(), {closure#3}()

### Community 16 - "FriendRepository"
Cohesion: 0.09
Nodes (4): FriendController, FriendController, GameController, FriendRepository

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - "AbstractCard"
Cohesion: 0.10
Nodes (3): AbstractCard, MatchResultCard, SystemEventCard

### Community 20 - "MessageService"
Cohesion: 0.07
Nodes (13): {closure#1}(), {closure#10}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}() (+5 more)

### Community 22 - ".nowSql"
Cohesion: 0.05
Nodes (16): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#3}(), {closure#4}(), {closure#5}() (+8 more)

### Community 23 - "DuelService"
Cohesion: 0.11
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.07
Nodes (20): MessageRules, SocialNotifications, SocialPeople, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}() (+12 more)

### Community 26 - "Request"
Cohesion: 0.14
Nodes (3): DeviceController, PageController, Request

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - ".transaction"
Cohesion: 0.07
Nodes (10): CategoryEngine, {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), SocialOpponents, {closure#33}() (+2 more)

### Community 30 - "FantasySettings"
Cohesion: 0.08
Nodes (6): {closure#2}(), {closure#6}(), JobScheduler, GameweekReadiness, UsageMeter, FantasySettings

### Community 32 - "SocialChallenges"
Cohesion: 0.09
Nodes (7): ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, {closure#188}(), {closure#189}(), {closure#190}()

### Community 33 - "RankedLeagues"
Cohesion: 0.10
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.08
Nodes (5): {closure#1}(), DecisionEngine, SafetySettings, Severity, SpamGuard

### Community 35 - "CareerDiagnostics"
Cohesion: 0.12
Nodes (11): CareerDiagnostics, CareerMigrator, 2. Rozhodnutí (ADR), ADR‑1: Oddělená databáze `dartiqo_carreer`, ADR‑2: Integrita mezi databázemi v aplikační vrstvě, ADR‑3: Migrace jen pro kariérní DB, ADR‑5: Ukládání, souběh a idempotence, ADR‑6: Referenční data PDC vs. herní svět (+3 more)

### Community 36 - "tactical.php"
Cohesion: 0.07
Nodes (19): TacticalAdmin, {closure#10}(), {closure#12}(), {closure#13}(), {closure#20}(), {closure#21}(), {closure#24}(), {closure#25}() (+11 more)

### Community 37 - "TournamentSettings"
Cohesion: 0.03
Nodes (19): BudgetExceeded, Cache, Extractor, OpenAiClient, ProviderRegistry, ApifyProvider, FacebookDiscoveryProvider, ManualImportProvider (+11 more)

### Community 38 - "Fantasy"
Cohesion: 0.07
Nodes (10): {closure#9}(), Fantasy, SimulationCommunity, {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}() (+2 more)

### Community 39 - "TournamentRepository"
Cohesion: 0.07
Nodes (9): Distance, Deduplicator, ImportContext, {closure#1}(), ImportPipeline, VerificationEngine, {closure#1}(), Text (+1 more)

### Community 40 - "SafetyShield"
Cohesion: 0.07
Nodes (9): OpenAiTranscriber, SafetyMaintenance, {closure#1}(), SafetyShield, {closure#27}(), {closure#28}(), {closure#36}(), {closure#37}() (+1 more)

### Community 41 - "MessageRepository"
Cohesion: 0.04
Nodes (16): {closure#2}(), {closure#4}(), {closure#6}(), MessageRepository, {closure#1}(), {closure#17}(), {closure#18}(), {closure#19}() (+8 more)

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - "f"
Cohesion: 0.15
Nodes (67): fantasy_db(), {closure#15}(), adv_missions(), adv_trophies(), adv_xp(), {closure#1}(), {closure#14}(), {closure#22}() (+59 more)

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
Cohesion: 0.04
Nodes (12): {closure#1}(), Divisions, GameweekCatalog, PlayerMarket, Scout, MissionEngine, TrophyEngine, TacticalReport (+4 more)

### Community 48 - "CreateContext"
Cohesion: 0.02
Nodes (22): SocialPayload, {closure#4}(), AbstractType, AchievementType, ChallengeType, CreateContext, FindOpponentType, MatchType (+14 more)

### Community 49 - "TeamService"
Cohesion: 0.05
Nodes (20): {closure#3}(), {closure#5}(), {closure#7}(), {closure#1}(), PlayerPhoto, {closure#9}(), Money, {closure#1}() (+12 more)

### Community 50 - "DiscoveryResult"
Cohesion: 0.07
Nodes (9): DiscoveryResult, {closure#1}(), HtmlText, CalendarImportProvider, SourceProvider, {closure#1}(), WebsiteImportProvider, SafeHttp (+1 more)

### Community 52 - "TournamentController.php"
Cohesion: 0.09
Nodes (27): {closure#10}(), {closure#11}(), {closure#14}(), {closure#15}(), {closure#19}(), {closure#20}(), {closure#21}(), {closure#22}() (+19 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.12
Nodes (4): {closure#37}(), FcmTokenRepository, FriendNotifier, PushService

### Community 55 - "TournamentHub"
Cohesion: 0.07
Nodes (5): TournamentPublicController, Geocoder, JobRunner, Audit, TournamentHub

### Community 56 - "NotificationService"
Cohesion: 0.14
Nodes (4): NotificationService, {closure#1}(), {closure#6}(), NotificationSweep

### Community 57 - ".scanVideo"
Cohesion: 0.15
Nodes (4): ExternalTools, ImageInspector, Ocr, VideoInspector

### Community 58 - "tn"
Cohesion: 0.11
Nodes (6): at(), nn(), on(), sn, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (12): ct(), ge(), gs(), ls, ms(), ps(), rs, _s() (+4 more)

### Community 60 - "MatchRepository"
Cohesion: 0.08
Nodes (5): LiveMatchController, MatchController, LiveController, MatchRepository, {closure#177}()

### Community 62 - "PlayerStats"
Cohesion: 0.13
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 64 - "ClubService"
Cohesion: 0.10
Nodes (7): {closure#65}(), {closure#2}(), {closure#3}(), ClubService, ManagerLevel, ManagerXp, XpLedger

### Community 65 - "SocialService.php"
Cohesion: 0.05
Nodes (4): {closure#12}(), {closure#31}(), {closure#9}(), SocialPostTypes

### Community 67 - "n"
Cohesion: 0.10
Nodes (19): a(), aa(), afterDatasetsUpdate(), Di(), Do(), g(), _i(), ko (+11 more)

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.12
Nodes (14): Database, {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}() (+6 more)

### Community 69 - ".json"
Cohesion: 0.09
Nodes (8): ApiController, OnlineMatchController, RankedController, {closure#6}(), {closure#7}(), {closure#9}(), SafetyController, 1. Analýza existujícího projektu

### Community 71 - "RadarAdmin"
Cohesion: 0.09
Nodes (7): {closure#3}(), TournamentAdminController, {closure#4}(), RadarAdmin, {closure#50}(), {closure#51}(), {closure#52}()

### Community 72 - "DataValidator"
Cohesion: 0.03
Nodes (33): JobQueue, ConflictResolver, {closure#1}(), {closure#3}(), {closure#6}(), {closure#7}(), {closure#8}(), DataOrchestrator (+25 more)

### Community 73 - ".count"
Cohesion: 0.10
Nodes (12): SimulationReport, {closure#2}(), {closure#5}(), {closure#8}(), {closure#9}(), {closure#4}(), {closure#9}(), fresh_db() (+4 more)

### Community 74 - "ContentSnapshot"
Cohesion: 0.03
Nodes (12): BioAdapter, CommentAdapter, ContentAdapter, MessageAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter, ReporterScoped (+4 more)

### Community 75 - ".input"
Cohesion: 0.10
Nodes (35): {closure#9}(), {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+27 more)

### Community 76 - "StrikeService"
Cohesion: 0.07
Nodes (7): {closure#5}(), AuditLog, {closure#1}(), ForbiddenException, RestrictedException, SafetyException, StrikeService

### Community 77 - "e"
Cohesion: 0.08
Nodes (23): e(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#1}() (+15 more)

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (3): NewsArticleWriter, {closure#2}(), {closure#3}()

### Community 80 - "DartiqoLiveProvider"
Cohesion: 0.08
Nodes (4): DartiqoLiveProvider, UnconfiguredProProvider, WatchProvider, {closure#1}()

### Community 81 - "tournaments/run.php"
Cohesion: 0.10
Nodes (43): aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#16}(), {closure#18}() (+35 more)

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 88 - "SocialService"
Cohesion: 0.04
Nodes (31): SocialNotFound, SocialRepository, {closure#28}(), SocialService, {closure#35}(), {closure#18}(), {closure#19}(), {closure#20}() (+23 more)

### Community 90 - ".edit"
Cohesion: 0.09
Nodes (17): SocialText, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}(), {closure#208}() (+9 more)

### Community 91 - "GroupService"
Cohesion: 0.14
Nodes (3): {closure#1}(), {closure#5}(), GroupService

### Community 92 - "renderRegister"
Cohesion: 0.18
Nodes (18): api(), appPage(), avatarMarkup(), bindAvatar(), load(), bindCommon(), bindTraining(), cropPhoto() (+10 more)

### Community 93 - "package.json"
Cohesion: 0.14
Nodes (15): fs, postcss, tw, devDependencies, postcss@8.5.23, tailwindcss@4.2.1, @tailwindcss/postcss@4.2.1, name (+7 more)

### Community 94 - ".fetch"
Cohesion: 0.05
Nodes (28): {closure#9}(), {closure#1}(), JobRunner, {closure#1}(), {closure#2}(), {closure#3}(), {closure#8}(), {closure#1}() (+20 more)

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
Nodes (50): {closure#12}(), {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}(), {closure#20}() (+42 more)

### Community 99 - ".sendToGroup"
Cohesion: 0.18
Nodes (3): MessageCard, {closure#11}(), {closure#20}()

### Community 100 - "engine"
Cohesion: 0.05
Nodes (111): career_db(), advanceUntilType(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}() (+103 more)

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.07
Nodes (4): MessageCards, {closure#1}(), {closure#1}(), Engagement

### Community 102 - "App\Fantasy\Support\FantasyException"
Cohesion: 0.03
Nodes (9): {closure#3}(), {closure#4}(), {closure#6}(), {closure#8}(), {closure#9}(), {closure#7}(), {closure#1}(), Clock (+1 more)

### Community 103 - "SeasonSimulator"
Cohesion: 0.14
Nodes (3): ManagerStrategy, {closure#15}(), SeasonSimulator

### Community 104 - "fantasy/admin.php"
Cohesion: 0.15
Nodes (28): audits(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#16}() (+20 more)

### Community 105 - "DARTIQO FANTASY – architektura"
Cohesion: 0.15
Nodes (12): 10. Provoz, 14. Tactical Five, 3. ER diagram, 5. API kontrakty, 7. Fáze 1 – Foundation (výsledek), 8. Rizika a otevřené otázky, 9. Roadmapa, DARTIQO FANTASY – architektura (+4 more)

### Community 106 - "App\Safety\SafetyShield"
Cohesion: 0.09
Nodes (8): ModerationProvider, OpenAiModeration, ProviderRejected, ProviderUnavailable, Testy, FakeModeration, {closure#1}(), {closure#13}()

### Community 107 - "VerifiedHistoryDataset"
Cohesion: 0.13
Nodes (3): VerifiedHistoryDataset, {closure#2}(), {closure#4}()

### Community 108 - "BattleView"
Cohesion: 0.14
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 109 - ".clean"
Cohesion: 0.10
Nodes (6): {closure#1}(), Finder, Preferences, {closure#14}(), {closure#15}(), {closure#17}()

### Community 112 - "SecretStore"
Cohesion: 0.08
Nodes (7): DartConnectApiProvider, DataCache, OpenAiResponsesClient, SecretStore, {closure#101}(), {closure#96}(), {closure#97}()

### Community 113 - "battles.php"
Cohesion: 0.09
Nodes (7): {closure#4}(), CheckoutCard, {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#14}()

### Community 114 - "TurnajeOrgProvider"
Cohesion: 0.06
Nodes (3): CsoTerminovkaProvider, ListingProvider, TurnajeOrgProvider

### Community 115 - "FantasyController.php"
Cohesion: 0.06
Nodes (72): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+64 more)

### Community 117 - ".time"
Cohesion: 0.10
Nodes (9): {closure#13}(), {closure#34}(), {closure#4}(), {closure#41}(), {closure#9}(), Notifier, Facts, TournamentPayload (+1 more)

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 121 - "Submissions"
Cohesion: 0.14
Nodes (3): Comments, Submissions, RateLimit

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.14
Nodes (4): MomentController, MomentRepository, MomentPayload, MomentStorage

### Community 125 - "App\Safety\Admin\TrustCenter"
Cohesion: 0.08
Nodes (3): ClubLogoAdapter, {closure#4}(), Quarantine

### Community 128 - "UserRepository"
Cohesion: 0.07
Nodes (7): AuthController, PeopleController, AuthController, ProfileController, View, UserRepository, ProfileService

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 132 - ".mean"
Cohesion: 0.26
Nodes (4): MatchHistory, {closure#5}(), SkillEngine, Stats

### Community 133 - "DataAdmin"
Cohesion: 0.13
Nodes (4): {closure#3}(), DataAdmin, {closure#103}(), {closure#104}()

### Community 135 - "PriceEngine"
Cohesion: 0.16
Nodes (3): {closure#1}(), {closure#7}(), PriceEngine

### Community 136 - ".nowSql"
Cohesion: 0.06
Nodes (8): {closure#1}(), ClubProfiles, Community, HeadToHead, {closure#1}(), LeagueService, ShareCards, FantasyException

### Community 139 - "tournaments/admin/_helpers.php"
Cohesion: 0.14
Nodes (12): {closure#1}(), fa_form(), fa_reason(), tr_ago(), tr_btn(), tr_date(), tr_form(), tr_here() (+4 more)

### Community 140 - "ClubLogos"
Cohesion: 0.17
Nodes (3): ClubLogos, LogoModeration, ShieldLogoModeration

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 143 - "PdcDataImporter"
Cohesion: 0.08
Nodes (14): PdcCatalogAdapter, PdcDataImporter, 1. Výchozí stav projektu (analýza), 3. Datový model (fáze 1), 5. API, 5a. Data a simulační hodnoty, 6. Bezpečnost, 7. Provoz (+6 more)

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 147 - "fantasy/admin/_helpers.php"
Cohesion: 0.14
Nodes (6): {closure#3}(), fa_badge(), fa_check(), fa_json(), {closure#1}(), {closure#2}()

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 153 - "TournamentCard"
Cohesion: 0.15
Nodes (3): TournamentCard, TournamentType, TournamentShare

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 161 - "b"
Cohesion: 0.17
Nodes (6): b(), ce(), de, he(), Qs, te()

### Community 234 - "groups.php"
Cohesion: 0.03
Nodes (12): {closure#10}(), {closure#14}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}() (+4 more)

### Community 236 - "ok"
Cohesion: 0.32
Nodes (13): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+5 more)

### Community 238 - "data.php"
Cohesion: 0.33
Nodes (3): {closure#1}(), {closure#4}(), tr_link()

### Community 239 - "CareerException"
Cohesion: 0.04
Nodes (21): CareerEngine, {closure#1}(), {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}() (+13 more)

### Community 240 - "InvalidArgumentException"
Cohesion: 0.06
Nodes (7): CareerPhotos, {closure#5}(), {closure#3}(), OnlineX01, {closure#2}(), {closure#2}(), {closure#3}()

### Community 241 - "RankingEngine"
Cohesion: 0.07
Nodes (13): {closure#2}(), {closure#3}(), QualificationEngine, RankingEngine, Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`), Fáze 1 – Foundation ✅ (tato větev), Fáze 2 – Playable Career ✅ (+5 more)

### Community 242 - "TournamentEngine.php"
Cohesion: 0.05
Nodes (16): CalendarEngine, {closure#4}(), {closure#1}(), {closure#3}(), {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}() (+8 more)

### Community 259 - "app"
Cohesion: 0.14
Nodes (9): FantasyAdminController, app(), asset(), auth(), bot_photo(), load_env_file(), tournaments_db(), url() (+1 more)

### Community 260 - "security.php"
Cohesion: 0.13
Nodes (5): {closure#10}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#6}()

### Community 264 - "RuntimeException"
Cohesion: 0.18
Nodes (3): BudgetExceeded, ProviderUnavailable, {closure#1}()

### Community 266 - "4. Moduly (`app/Career`)"
Cohesion: 0.07
Nodes (17): {closure#2}(), CareerCalibration, {closure#1}(), CareerChronicle, CareerWorld, PlayerProfileFactory, SeasonCloser, WorldGenerator (+9 more)

### Community 269 - "2. Rozhodnutí (ADR)"
Cohesion: 0.17
Nodes (11): 2. Rozhodnutí (ADR), ADR-F10: Server rozhoduje, klient zobrazuje, ADR-F1: Oddělená DB `dartiqo_fantasy`, ADR-F2: Integrita napříč DB v aplikační vrstvě, ADR-F3: Sdílená profesionální vrstva `pro_*`, ADR-F4: Peníze jako celé libry v `BIGINT`, ADR-F5: Append-only ledger, ADR-F6: Jeden klub na uživatele navždy (+3 more)

### Community 270 - "Schemas"
Cohesion: 0.23
Nodes (6): Schemas, 6. Fáze 0 – Data Feasibility (výsledek), {closure#64}(), {closure#65}(), {closure#66}(), {closure#68}()

### Community 284 - "App\Core\Database"
Cohesion: 0.03
Nodes (25): {closure#1}(), MatchContract, {closure#2}(), {closure#3}(), {closure#1}(), Ledger, {closure#1}(), {closure#2}() (+17 more)

### Community 285 - "TACTICAL FIVE – podklady, stav a výsledky"
Cohesion: 0.18
Nodes (10): 2. Seznam změněných mechanik, 3. Návrh databázových migrací, 4. Seznam ovlivněných souborů, 5. Technický plán, 6. Analýza rizik migrace, 7. Návrh automatizovaných testů, 8. Stav po implementaci (18. 12. 2026), Co čeká (+2 more)

### Community 290 - "App\Controllers\Api\SocialWatchController"
Cohesion: 0.39
Nodes (4): {closure#1}(), {closure#2}(), {closure#3}(), SocialWatchController

### Community 291 - ".show"
Cohesion: 0.22
Nodes (8): {closure#30}(), {closure#31}(), {closure#5}(), {closure#17}(), {closure#41}(), {closure#43}(), {closure#45}(), {closure#46}()

### Community 292 - "DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost"
Cohesion: 0.15
Nodes (12): 1. Ověřená historie – BLOKUJE, 2. Výsledky syntetického modelu (3 semínka × 30 kol × 72 manažerů), 3. Návrhy změn pravidel (k rozhodnutí, NEJSOU zapnuté), 3a. Cenový index v2 (zapnuto), 4. Varianta: kapitál £88M + Major ×1,25 + rotace 4/10 (index v1, 3 semínka), 5. Zátěžový test (2 000 klubů, 3 kola, 8 souběžných procesů), 6. Bezpečnost (bod 29 zadání), 7. Tactical Five (syntetický model, 128 hráčů, 24 kol, 52 manažerů) (+4 more)

### Community 294 - "13. Pokročilé funkce (fáze 9)"
Cohesion: 0.25
Nodes (8): 13. Pokročilé funkce (fáze 9), Divize (`Community/Divisions`), Head-to-Head (`Community/HeadToHead`), Manager XP a trofeje (`Club/ManagerXp`, `Progression/XpLedger`, `Progression/TrophyEngine`), Mise kola (`Progression/MissionEngine`), Premier League Fantasy (`Special/PremierLeagueFantasy`), Scout (`Pro/Scout`), Testy

### Community 297 - "12. Herní jádro, ekonomika a bodování (fáze 3–4)"
Cohesion: 0.29
Nodes (7): 12. Herní jádro, ekonomika a bodování (fáze 3–4), Bodování, Herní kolo, Karty, Odměny, ceny, žebříčky, Rotace, Sestava a přestupy

### Community 307 - "schedule.php"
Cohesion: 0.50
Nodes (3): {closure#1}(), {closure#2}(), {closure#3}()

## Knowledge Gaps
- **173 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `App\Repositories\OnlineMatchRepository` to `UserRepository`, `AvatarAdapter`, `MatchRepository.php`, `social/run.php`, `TournamentEngine`, `BlockService`, `4. Moduly (`app/Career`)`, `safety/run.php`, `SocialMediaStorage`, `2. Rozhodnutí (ADR)`, `DeterministicRandom`, `PdcDataImporter`, `FriendRepository`, `MessageInvites`, `DuelService`, `engagement.php`, `SocialPeople`, `BattleService`, `App\Core\Database`, `.transaction`, `TrustCenter`, `DartiqoCommunity`, `RankedLeagues`, `SafetySettings`, `CareerDiagnostics`, `SocialChallenges`, `PdcDataImporter.php`, `SocialNotifications.php`, `SafetyShield`, `OnlineMatchRepository`, `DartiqoStatsReader`, `CareerDiagnostics.php`, `.fetchAll`, `MomentRepository.php`, `App\Social\Stories\StoryRepository`, `PushService`, `MatchRepository`, `PlayerStats`, `Application`, `.json`, `CardContext`, `.count`, `ContentSnapshot`, `StrikeService`, `NewsArticleWriter`, `FriendDossier`, `PlayerXp`, `TournamentEngine.php`, `SocialService`, `Closure`, `.fetch`, `App\Social\SocialPeople`, `App\Fantasy\Support\FantasyException`, `groups.php`, `App\Safety\SafetyShield`, `VerifiedHistoryDataset`, `CareerException`, `InvalidArgumentException`, `RankingEngine`, `TournamentEngine.php`, `MomentRepository`, `App\Safety\Admin\TrustCenter`?**
  _High betweenness centrality (0.173) - this node is a cross-community bridge._
- **Are the 3 inferred relationships involving `Database` (e.g. with `1. Výchozí stav projektu (analýza)` and `1. Analýza existujícího projektu`) actually correct?**
  _`Database` has 3 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `Application` connect `Application` to `social/run.php`, `CareerDiagnostics`, `App\Repositories\OnlineMatchRepository`, `app`, `Auth`, `.json`, `SafetyShield`, `engine`, `groups.php`, `safety/run.php`, `2. Rozhodnutí (ADR)`, `PdcDataImporter`, `PushService`, `TournamentHub`, `Request`, `MomentRepository`, `Router`?**
  _High betweenness centrality (0.043) - this node is a cross-community bridge._
- **Are the 84 inferred relationships involving `f()` (e.g. with `{closure#24}()` and `{closure#9}()`) actually correct?**
  _`f()` has 84 INFERRED edges - model-reasoned connections that need verification._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.019846708288919344 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `Request` to `UserRepository`, `Application`, `.requireUser`, `.json`, `.all`, `safety/run.php`, `SocialController.php`, `App\Core\Request`, `CareerException`, `FriendRepository`, `MomentRepository`, `InvalidArgumentException`, `TournamentController.php`, `MatchRepository`, `SafetyAdminController`, `Router`?**
  _High betweenness centrality (0.043) - this node is a cross-community bridge._