# Graph Report - fantasy-phase1  (2026-12-17)

## Corpus Check
- 646 files · ~575,212 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 13 file(s) not represented in the graph (top: (none) 11, .example 1, .plist 1)

## Summary
- 7541 nodes · 21535 edges · 297 communities (133 shown, 164 thin omitted)
- Extraction: 78% EXTRACTED · 22% INFERRED · 0% AMBIGUOUS · INFERRED: 4644 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `69ecc26a`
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
- .transaction
- DuelService
- engagement.php
- SocialPeople
- Request
- BattleService
- no
- SocialOpponents
- FantasySettings
- TrustCenter
- SocialChallenges
- RankedLeagues
- SafetySettings
- CareerDiagnostics
- engine
- TournamentSettings
- Fantasy
- TournamentRepository
- SafetyShield
- App\Social\Messages\MessageService
- app.js
- f
- TextNormalizer
- jn
- WatchMatchCard
- ManagerXp
- CreateContext
- TeamService
- DiscoveryResult
- TournamentController.php
- Zt
- PushService
- engine
- NotificationService
- .scanVideo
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
- .users
- ContentSnapshot
- .input
- SafetyException
- e
- LiveMatchPayload
- NewsArticleWriter
- DartiqoLiveProvider
- tournaments/run.php
- OpenAiWebSearchProvider
- n
- .present
- FriendDossier
- PlayerXp
- TournamentEngine.php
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
- RuntimeException
- ScoringEngine
- fantasy/admin.php
- DARTIQO FANTASY – architektura
- App\Safety\SafetyShield
- VerifiedHistoryDataset
- BattleView
- MatchEngine
- SeasonSimulator
- Cs
- SecretStore
- battles.php
- TurnajeOrgProvider
- FantasyController.php
- PdcDatasetValidator
- .time
- ranked-ui.php
- StrikeService
- MessageRepository
- PremierLeagueFantasy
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
- SocialPayload
- DataAdmin
- Auth
- ClubLogoAdapter
- .nowSql
- App\Repositories\OnlineMatchRepository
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
- .canMessage
- applyHit
- ProDataImporter
- announce-local.sh
- board.js
- Provider
- MissionEngine.php
- f
- App\Core\Request
- data.php
- CareerException
- OnlineX01
- .fetchAll
- TournamentEngine.php
- admin/tournament.php
- .register
- fantasy/admin/sources.php
- app
- WatchService
- 1. Výchozí stav projektu (analýza)
- CareerQueries
- CareerMigrator
- Career Difficulty Scaling Implementation Plan
- PlayerProfileFactory
- MessageAdapter
- App\Core\Database
- WatchProviders
- DuelType
- Community
- SocialNotifications
- sn
- App\Fantasy\Season\CategoryEngine
- WatchProvider
- DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost
- UnconfiguredProProvider
- {closure#1}
- .react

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
- `ADR-F10: Server rozhoduje, klient zobrazuje` --references--> `Clock`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Support/Clock.php
- `7. Fáze 1 – Foundation (výsledek)` --references--> `game_open()`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → tests/fantasy/game.php
- `Herní kolo` --references--> `GameweekReadiness`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Data/GameweekReadiness.php
- `5. API` --references--> `CareerEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/CareerEngine.php
- `ADR‑7: Normalizace oproti návrhu v zadání` --references--> `CalendarEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Engine/CalendarEngine.php

## Import Cycles
- None detected.

## Communities (297 total, 164 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.03
Nodes (98): addElements(), ai(), an(), ao(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw(), beforeLayout() (+90 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (105): {closure#10}(), {closure#101}(), {closure#103}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#11}(), {closure#110}() (+97 more)

### Community 2 - ".insert"
Cohesion: 0.08
Nodes (14): {closure#2}(), {closure#1}(), {closure#1}(), {closure#3}(), {closure#6}(), {closure#3}(), {closure#1}(), {closure#2}() (+6 more)

### Community 3 - ".requireUser"
Cohesion: 0.04
Nodes (9): ApiController, SocialController, SocialMessagesController, {closure#1}(), {closure#2}(), {closure#3}(), SocialWatchController, TournamentController (+1 more)

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - "fantasy/run.php"
Cohesion: 0.06
Nodes (70): FixtureProvider, fantasy_db(), {closure#11}(), {closure#2}(), {closure#1}(), {closure#10}(), {closure#100}(), {closure#102}() (+62 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.08
Nodes (7): FinanceEngine, {closure#1}(), TournamentEngine, TournamentStages, {closure#2}(), {closure#3}(), {closure#59}()

### Community 7 - "GameAdmin"
Cohesion: 0.07
Nodes (7): {closure#3}(), {closure#4}(), {closure#6}(), {closure#8}(), GameAdmin, ShareCards, {closure#2}()

### Community 8 - "messages.php"
Cohesion: 0.03
Nodes (51): ContentRejectedException, {closure#10}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}() (+43 more)

### Community 9 - ".all"
Cohesion: 0.07
Nodes (30): CareerJson, CareerViews, CareerController, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}() (+22 more)

### Community 10 - "safety/run.php"
Cohesion: 0.04
Nodes (60): {closure#1}(), {closure#5}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}() (+52 more)

### Community 11 - "SocialMediaStorage"
Cohesion: 0.04
Nodes (29): SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, SocialQuotaExceeded, StoryCleaner, StoryRepository, StoryService, CreateContext (+21 more)

### Community 12 - "Js"
Cohesion: 0.06
Nodes (8): Ae(), d(), Di(), js(), Js, qs(), Xs(), Y()

### Community 13 - "SocialController.php"
Cohesion: 0.07
Nodes (52): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}() (+44 more)

### Community 14 - "Ns"
Cohesion: 0.06
Nodes (11): As(), Bn(), _calculateBarValuePixels(), initialize(), Ls(), Ns, g(), Rs() (+3 more)

### Community 15 - "DeterministicRandom"
Cohesion: 0.07
Nodes (11): {closure#1}(), DartAI, MatchSimulator, {closure#1}(), PlayerProfileFactory, VisitSimulator, WorldSeeder, DeterministicRandom (+3 more)

### Community 16 - "FriendRepository"
Cohesion: 0.12
Nodes (3): FriendController, View, FriendRepository

### Community 18 - "va"
Cohesion: 0.06
Nodes (15): _a(), Ci(), Eo, f(), generateLabels(), getCenterPoint(), Hs, ki() (+7 more)

### Community 19 - "AbstractCard"
Cohesion: 0.10
Nodes (3): AbstractCard, MatchResultCard, SystemEventCard

### Community 20 - "MessageService"
Cohesion: 0.06
Nodes (16): {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#6}(), MessageService, {closure#10}() (+8 more)

### Community 22 - ".transaction"
Cohesion: 0.09
Nodes (8): {closure#3}(), ClubService, {closure#3}(), {closure#7}(), GameweekEngine, {closure#33}(), {closure#40}(), {closure#42}()

### Community 23 - "DuelService"
Cohesion: 0.11
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.11
Nodes (18): SocialPeople, StoryLayers, {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}(), {closure#240}(), {closure#241}() (+10 more)

### Community 26 - "Request"
Cohesion: 0.04
Nodes (13): AuthController, DeviceController, FriendController, LiveMatchController, MatchController, PeopleController, RankedController, GameController (+5 more)

### Community 28 - "no"
Cohesion: 0.03
Nodes (32): a(), aa(), afterDatasetsUpdate(), bo, buildLookupTable(), buildTicks(), ca(), configure() (+24 more)

### Community 29 - "SocialOpponents"
Cohesion: 0.17
Nodes (6): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), SocialOpponents

### Community 30 - "FantasySettings"
Cohesion: 0.13
Nodes (4): GameweekReadiness, UsageMeter, FantasySettings, SeasonService

### Community 31 - "TrustCenter"
Cohesion: 0.16
Nodes (3): {closure#4}(), TrustCenter, {closure#36}()

### Community 32 - "SocialChallenges"
Cohesion: 0.09
Nodes (7): ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, {closure#188}(), {closure#189}(), {closure#190}()

### Community 33 - "RankedLeagues"
Cohesion: 0.11
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.08
Nodes (5): {closure#1}(), DecisionEngine, SafetySettings, Severity, SpamGuard

### Community 35 - "CareerDiagnostics"
Cohesion: 0.12
Nodes (9): CareerDiagnostics, 2. Rozhodnutí (ADR), ADR‑1: Oddělená databáze `dartiqo_carreer`, ADR‑2: Integrita mezi databázemi v aplikační vrstvě, ADR‑3: Migrace jen pro kariérní DB, ADR‑4: Virtuální čas, ADR‑5: Ukládání, souběh a idempotence, ADR‑6: Referenční data PDC vs. herní svět (+1 more)

### Community 36 - "engine"
Cohesion: 0.08
Nodes (36): {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#19}(), {closure#20}(), {closure#21}() (+28 more)

### Community 37 - "TournamentSettings"
Cohesion: 0.03
Nodes (19): BudgetExceeded, Cache, Extractor, JobRunner, OpenAiClient, ProviderRegistry, ApifyProvider, PosterVisionProvider (+11 more)

### Community 38 - "Fantasy"
Cohesion: 0.04
Nodes (19): {closure#1}(), {closure#8}(), {closure#9}(), Fantasy, SimulationCommunity, SimulationDatabase, Clock, {closure#1}() (+11 more)

### Community 39 - "TournamentRepository"
Cohesion: 0.06
Nodes (9): Distance, Geocoder, Deduplicator, ImportContext, {closure#1}(), ImportPipeline, VerificationEngine, Text (+1 more)

### Community 40 - "SafetyShield"
Cohesion: 0.07
Nodes (6): ContentAdapter, {closure#1}(), SafetyMaintenance, {closure#1}(), SafetyShield, {closure#1}()

### Community 41 - "App\Social\Messages\MessageService"
Cohesion: 0.07
Nodes (15): {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), GroupService, {closure#1}(), {closure#17}(), {closure#18}() (+7 more)

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - "f"
Cohesion: 0.19
Nodes (47): {closure#15}(), adv_missions(), adv_trophies(), adv_xp(), {closure#1}(), {closure#12}(), {closure#14}(), {closure#22}() (+39 more)

### Community 44 - "TextNormalizer"
Cohesion: 0.10
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 47 - "ManagerXp"
Cohesion: 0.06
Nodes (6): {closure#1}(), ManagerLevel, ManagerXp, Divisions, TrophyEngine, XpLedger

### Community 48 - "CreateContext"
Cohesion: 0.02
Nodes (17): AbstractType, AchievementType, ChallengeType, FantasyType, FindOpponentType, MatchType, MomentType, PhotoType (+9 more)

### Community 49 - "TeamService"
Cohesion: 0.11
Nodes (11): {closure#2}(), Ledger, {closure#4}(), {closure#2}(), {closure#1}(), {closure#5}(), {closure#6}(), TeamService (+3 more)

### Community 50 - "DiscoveryResult"
Cohesion: 0.06
Nodes (11): DiscoveryResult, {closure#1}(), HtmlText, CalendarImportProvider, FacebookDiscoveryProvider, OpenAIWebSearchProvider, SourceProvider, {closure#1}() (+3 more)

### Community 52 - "TournamentController.php"
Cohesion: 0.04
Nodes (35): {closure#10}(), {closure#11}(), {closure#13}(), {closure#15}(), {closure#19}(), {closure#20}(), {closure#21}(), {closure#22}() (+27 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 54 - "PushService"
Cohesion: 0.12
Nodes (4): {closure#37}(), FcmTokenRepository, FriendNotifier, PushService

### Community 55 - "engine"
Cohesion: 0.05
Nodes (24): {closure#10}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}() (+16 more)

### Community 56 - "NotificationService"
Cohesion: 0.16
Nodes (4): NotificationService, {closure#1}(), {closure#6}(), NotificationSweep

### Community 57 - ".scanVideo"
Cohesion: 0.15
Nodes (5): ExternalTools, ImageInspector, Ocr, VideoInspector, ModerationProvider

### Community 58 - "tn"
Cohesion: 0.12
Nodes (4): at(), Qs, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (14): be(), ct(), ge(), gs(), ls, ms(), pe(), ps() (+6 more)

### Community 60 - "SocialRepository"
Cohesion: 0.05
Nodes (12): SocialRepository, {closure#18}(), {closure#19}(), {closure#20}(), {closure#209}(), {closure#42}(), {closure#48}(), {closure#51}() (+4 more)

### Community 62 - "PlayerStats"
Cohesion: 0.13
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 65 - "SocialService.php"
Cohesion: 0.06
Nodes (4): {closure#12}(), {closure#31}(), {closure#5}(), {closure#9}()

### Community 67 - "career/dashboard.php"
Cohesion: 0.12
Nodes (3): {closure#13}(), {closure#6}(), career_label()

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.11
Nodes (13): {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}() (+5 more)

### Community 69 - ".json"
Cohesion: 0.13
Nodes (3): OnlineMatchController, {closure#9}(), SafetyController

### Community 71 - "RadarAdmin"
Cohesion: 0.06
Nodes (13): {closure#3}(), TournamentAdminController, {closure#4}(), RadarAdmin, Claims, {closure#1}(), {closure#14}(), {closure#15}() (+5 more)

### Community 72 - "DataValidator"
Cohesion: 0.07
Nodes (11): JobQueue, JobScheduler, DataValidator, FantasyDataCollector, ImportJournal, RankingImporter, ScopedProvider, {closure#1}() (+3 more)

### Community 73 - ".users"
Cohesion: 0.13
Nodes (6): {closure#186}(), {closure#187}(), {closure#272}(), {closure#277}(), {closure#34}(), {closure#95}()

### Community 74 - "ContentSnapshot"
Cohesion: 0.04
Nodes (10): AvatarAdapter, BioAdapter, CommentAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter, ContentSnapshot, ModerationState (+2 more)

### Community 75 - ".input"
Cohesion: 0.11
Nodes (27): {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}() (+19 more)

### Community 76 - "SafetyException"
Cohesion: 0.08
Nodes (6): {closure#6}(), {closure#7}(), ForbiddenException, RateLimitedException, RestrictedException, SafetyException

### Community 77 - "e"
Cohesion: 0.08
Nodes (23): e(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#1}() (+15 more)

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (4): NewsArticleWriter, {closure#1}(), {closure#2}(), {closure#3}()

### Community 81 - "tournaments/run.php"
Cohesion: 0.10
Nodes (43): Engagement, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#18}() (+35 more)

### Community 82 - "OpenAiWebSearchProvider"
Cohesion: 0.06
Nodes (17): ConflictResolver, DataCache, OpenAiResponsesClient, OpenAiWebSearchProvider, Schemas, 11. Datové zdroje a automatický engine (fáze 2), 6. Fáze 0 – Data Feasibility (výsledek), Administrace `/app/admin/fantasy` (+9 more)

### Community 83 - "n"
Cohesion: 0.06
Nodes (29): b(), bn, ce(), de, Do(), e(), ei(), g() (+21 more)

### Community 87 - "TournamentEngine.php"
Cohesion: 0.09
Nodes (4): {closure#4}(), SeasonCloser, {closure#7}(), {closure#8}()

### Community 88 - "SocialService"
Cohesion: 0.05
Nodes (42): {closure#28}(), SocialService, {closure#30}(), {closure#31}(), {closure#5}(), {closure#162}(), {closure#17}(), {closure#202}() (+34 more)

### Community 90 - ".edit"
Cohesion: 0.09
Nodes (17): SocialText, {closure#104}(), {closure#163}(), {closure#164}(), {closure#165}(), {closure#206}(), {closure#207}(), {closure#208}() (+9 more)

### Community 91 - "4. Doménové služby"
Cohesion: 0.07
Nodes (11): {closure#1}(), {closure#3}(), {closure#6}(), {closure#7}(), {closure#8}(), DataOrchestrator, DataProvider, DARTIQO FANTASY – test datové proveditelnosti (Data Engine) (+3 more)

### Community 92 - "renderRegister"
Cohesion: 0.18
Nodes (18): api(), appPage(), avatarMarkup(), bindAvatar(), load(), bindCommon(), bindTraining(), cropPhoto() (+10 more)

### Community 93 - "package.json"
Cohesion: 0.14
Nodes (15): fs, postcss, tw, devDependencies, postcss@8.5.23, tailwindcss@4.2.1, @tailwindcss/postcss@4.2.1, name (+7 more)

### Community 94 - ".query"
Cohesion: 0.05
Nodes (17): JobRunner, {closure#2}(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), {closure#10}(), {closure#11}() (+9 more)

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
Nodes (51): {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}(), {closure#20}(), {closure#23}() (+43 more)

### Community 99 - ".sendToGroup"
Cohesion: 0.18
Nodes (3): MessageCard, {closure#11}(), {closure#20}()

### Community 100 - "same"
Cohesion: 0.14
Nodes (47): career_db(), advanceUntilType(), {closure#10}(), {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#28}() (+39 more)

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.05
Nodes (16): {closure#10}(), {closure#2}(), {closure#8}(), {closure#9}(), {closure#25}(), {closure#28}(), {closure#7}(), {closure#1}() (+8 more)

### Community 102 - "RuntimeException"
Cohesion: 0.11
Nodes (3): BudgetExceeded, ProviderUnavailable, {closure#1}()

### Community 103 - "ScoringEngine"
Cohesion: 0.04
Nodes (11): {closure#12}(), {closure#3}(), {closure#6}(), GameweekCatalog, {closure#1}(), PlayerMarket, {closure#7}(), Scout (+3 more)

### Community 104 - "fantasy/admin.php"
Cohesion: 0.15
Nodes (28): audits(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#16}() (+20 more)

### Community 105 - "DARTIQO FANTASY – architektura"
Cohesion: 0.05
Nodes (37): 10. Provoz, 12. Herní jádro, ekonomika a bodování (fáze 3–4), 13. Pokročilé funkce (fáze 9), 2. Rozhodnutí (ADR), 3. ER diagram, 5. API kontrakty, 7. Fáze 1 – Foundation (výsledek), 8. Rizika a otevřené otázky (+29 more)

### Community 106 - "App\Safety\SafetyShield"
Cohesion: 0.10
Nodes (7): OpenAiModeration, OpenAiTranscriber, ProviderRejected, ProviderUnavailable, Testy, FakeModeration, {closure#13}()

### Community 107 - "VerifiedHistoryDataset"
Cohesion: 0.15
Nodes (6): SimulationReport, VerifiedHistoryDataset, fresh_db(), {closure#1}(), {closure#4}(), sim_run()

### Community 108 - "BattleView"
Cohesion: 0.14
Nodes (3): BattleView, BattleCard, {closure#14}()

### Community 109 - "MatchEngine"
Cohesion: 0.13
Nodes (9): MatchEngine, Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`), Fáze 2 – Playable Career ✅, Fáze 3 – Professional World ✅, Fáze 4 – Career Immersion ✅, Fáze 5 – Production Readiness, Rizika a závislosti zjištěné při analýze (+1 more)

### Community 110 - "SeasonSimulator"
Cohesion: 0.06
Nodes (6): Dataset, ManagerStrategy, Rng, {closure#8}(), SeasonSimulator, SyntheticDataset

### Community 112 - "SecretStore"
Cohesion: 0.14
Nodes (3): DartConnectApiProvider, SecretStore, {closure#101}()

### Community 113 - "battles.php"
Cohesion: 0.05
Nodes (11): {closure#4}(), CheckoutCard, {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#13}(), {closure#14}() (+3 more)

### Community 114 - "TurnajeOrgProvider"
Cohesion: 0.06
Nodes (3): CsoTerminovkaProvider, ListingProvider, TurnajeOrgProvider

### Community 115 - "FantasyController.php"
Cohesion: 0.07
Nodes (61): {closure#1}(), {closure#10}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}() (+53 more)

### Community 117 - ".time"
Cohesion: 0.09
Nodes (5): {closure#14}(), Notifier, Submissions, Facts, {closure#2}()

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 120 - "MessageRepository"
Cohesion: 0.06
Nodes (6): {closure#2}(), MessageRepository, SocialPush, {closure#15}(), {closure#63}(), {closure#72}()

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.13
Nodes (5): MomentController, MomentRepository, FileResponse, MomentPayload, MomentStorage

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 132 - "SocialPayload"
Cohesion: 0.06
Nodes (7): SocialPayload, {closure#4}(), PostType, ThisOrThatType, {closure#35}(), {closure#50}(), {closure#54}()

### Community 133 - "DataAdmin"
Cohesion: 0.07
Nodes (6): {closure#3}(), DataAdmin, {closure#2}(), {closure#6}(), {closure#103}(), {closure#104}()

### Community 136 - ".nowSql"
Cohesion: 0.07
Nodes (10): HeadToHead, {closure#1}(), {closure#2}(), {closure#3}(), {closure#8}(), LeagueService, {closure#13}(), {closure#4}() (+2 more)

### Community 139 - "tournaments/admin/_helpers.php"
Cohesion: 0.14
Nodes (12): {closure#1}(), fa_form(), fa_reason(), tr_ago(), tr_btn(), tr_date(), tr_form(), tr_here() (+4 more)

### Community 143 - "PdcDataImporter"
Cohesion: 0.09
Nodes (7): PdcCatalogAdapter, {closure#1}(), {closure#4}(), PdcDataImporter, 5a. Data a simulační hodnoty, {closure#58}(), {closure#59}()

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 146 - "RadarJobs"
Cohesion: 0.13
Nodes (3): {closure#1}(), RadarJobs, SourceCatalog

### Community 147 - "fantasy/admin/_helpers.php"
Cohesion: 0.14
Nodes (6): {closure#3}(), fa_badge(), fa_check(), fa_json(), {closure#1}(), {closure#2}()

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 153 - "TournamentCard"
Cohesion: 0.12
Nodes (4): TournamentCard, TournamentType, tournaments_db(), TournamentShare

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 236 - "f"
Cohesion: 0.11
Nodes (22): {closure#34}(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}() (+14 more)

### Community 237 - "App\Core\Request"
Cohesion: 0.10
Nodes (3): FantasyController, {closure#1}(), SocialGroupsController

### Community 238 - "data.php"
Cohesion: 0.33
Nodes (3): {closure#1}(), {closure#4}(), tr_link()

### Community 239 - "CareerException"
Cohesion: 0.06
Nodes (14): CareerEngine, {closure#1}(), {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}() (+6 more)

### Community 241 - ".fetchAll"
Cohesion: 0.05
Nodes (9): CareerStateReader, {closure#2}(), {closure#3}(), QualificationEngine, RankingEngine, {closure#4}(), {closure#1}(), BlockService (+1 more)

### Community 242 - "TournamentEngine.php"
Cohesion: 0.10
Nodes (10): {closure#1}(), {closure#3}(), {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine, GameDate (+2 more)

### Community 259 - "app"
Cohesion: 0.22
Nodes (8): FantasyAdminController, app(), asset(), auth(), bot_photo(), load_env_file(), url(), tsc_here()

### Community 261 - "1. Výchozí stav projektu (analýza)"
Cohesion: 0.18
Nodes (9): 1. Výchozí stav projektu (analýza), 3. Datový model (fáze 1), 5. API, 7. Provoz, Dartiqo Career – architektura, Dartiqo, Databáze, Kariéra (Dartiqo Career) (+1 more)

### Community 262 - "CareerQueries"
Cohesion: 0.07
Nodes (9): CareerPhotos, CareerQueries, {closure#11}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#5}() (+1 more)

### Community 263 - "CareerMigrator"
Cohesion: 0.24
Nodes (6): CareerMigrator, {closure#2}(), {closure#3}(), {closure#5}(), {closure#2}(), {closure#3}()

### Community 264 - "Career Difficulty Scaling Implementation Plan"
Cohesion: 0.29
Nodes (6): Career Difficulty Scaling Implementation Plan, Global Constraints, Review Focus, Task 1: Scale function and migration, Task 2: Apply the scale at creation and for later talents, Task 3: Show real values and difficulty labels in the app

### Community 266 - "PlayerProfileFactory"
Cohesion: 0.05
Nodes (13): CareerCalibration, CareerChronicle, CareerRules, CareerWorld, DartiqoStatsReader, SaveGameEngine, WorldGenerator, CareerAccess (+5 more)

### Community 284 - "App\Core\Database"
Cohesion: 0.04
Nodes (12): {closure#1}(), MatchContract, {closure#7}(), {closure#5}(), {closure#6}(), PriceEngine, RewardEngine, Audit (+4 more)

### Community 287 - "Community"
Cohesion: 0.11
Nodes (4): {closure#1}(), ClubProfiles, Community, DartiqoCommunity

### Community 289 - "sn"
Cohesion: 0.33
Nodes (3): nn(), on(), sn

### Community 292 - "DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost"
Cohesion: 0.20
Nodes (9): 1. Ověřená historie – BLOKUJE, 2. Výsledky syntetického modelu (3 semínka × 30 kol × 72 manažerů), 3. Návrhy změn pravidel (k rozhodnutí, NEJSOU zapnuté), 3a. Cenový index v2 (zapnuto), 4. Varianta: kapitál £88M + Major ×1,25 + rotace 4/10 (index v1, 3 semínka), 5. Zátěžový test (2 000 klubů, 3 kola, 8 souběžných procesů), 6. Bezpečnost (bod 29 zadání), DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost (+1 more)

### Community 296 - ".react"
Cohesion: 0.50
Nodes (3): {closure#271}(), {closure#273}(), {closure#276}()

## Knowledge Gaps
- **164 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `PlayerProfileFactory` to `UserRepository`, `social/run.php`, `.insert`, `.requireUser`, `1. Výchozí stav projektu (analýza)`, `TournamentEngine`, `CareerQueries`, `messages.php`, `CareerMigrator`, `App\Repositories\OnlineMatchRepository`, `SocialMediaStorage`, `DateTimeImmutable`, `MessageAdapter`, `DeterministicRandom`, `PdcDataImporter`, `FriendRepository`, `MessageInvites`, `.transaction`, `DuelService`, `engagement.php`, `SocialPeople`, `Request`, `BattleService`, `App\Core\Database`, `SocialOpponents`, `TrustCenter`, `SocialChallenges`, `RankedLeagues`, `SafetySettings`, `CareerDiagnostics`, `SocialNotifications`, `Fantasy`, `SafetyShield`, `PushService`, `SocialRepository`, `PlayerStats`, `Application`, `App\Repositories\OnlineMatchRepository`, `ContentSnapshot`, `SafetyException`, `NewsArticleWriter`, `FriendDossier`, `PlayerXp`, `TournamentEngine.php`, `Closure`, `.query`, `App\Social\SocialPeople`, `DARTIQO FANTASY – architektura`, `App\Safety\SafetyShield`, `VerifiedHistoryDataset`, `MatchEngine`, `CareerException`, `OnlineX01`, `.fetchAll`, `TournamentEngine.php`, `StrikeService`, `MessageRepository`, `MomentRepository`, `App\Safety\Admin\TrustCenter`?**
  _High betweenness centrality (0.163) - this node is a cross-community bridge._
- **Are the 3 inferred relationships involving `Database` (e.g. with `1. Výchozí stav projektu (analýza)` and `1. Analýza existujícího projektu`) actually correct?**
  _`Database` has 3 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.02586206896551724 - nodes in this community are weakly interconnected._
- **Why does `e()` connect `e` to `ui.php`, `Application`, `app`, `fantasy/admin/sources.php`, `app-career.php`, `public/dashboard.php`, `{closure#1}`, `tournaments/admin/_helpers.php`, `career/_helpers.php`, `data.php`, `app-nav.php`, `fantasy/admin/_helpers.php`, `admin/tournament.php`, `app-statistics.php`, `safety/settings.php`, `keywords.php`?**
  _High betweenness centrality (0.029) - this node is a cross-community bridge._
- **Are the 71 inferred relationships involving `f()` (e.g. with `{closure#24}()` and `{closure#9}()`) actually correct?**
  _`f()` has 71 INFERRED edges - model-reasoned connections that need verification._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.022857142857142857 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `Request` to `RankedLeagues`, `.register`, `.requireUser`, `Application`, `.json`, `.all`, `safety/run.php`, `.input`, `SocialController.php`, `App\Core\Request`, `CareerException`, `FriendRepository`, `PdcDataImporter`, `MomentRepository`, `SafetyAdminController`, `Router`?**
  _High betweenness centrality (0.026) - this node is a cross-community bridge._