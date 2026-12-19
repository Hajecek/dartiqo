# Graph Report - fantasy-tour-players  (2026-12-19)

## Corpus Check
- 685 files · ~675,872 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 13 file(s) not represented in the graph (top: (none) 11, .example 1, .plist 1)

## Summary
- 8035 nodes · 22999 edges · 313 communities (147 shown, 166 thin omitted)
- Extraction: 78% EXTRACTED · 22% INFERRED · 0% AMBIGUOUS · INFERRED: 5063 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `f596edf1`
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
- SocialPayload
- MessageService
- FantasySettings
- .nowSql
- DuelService
- engagement.php
- SocialPeople
- SafetyShield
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
- Clock.php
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
- .social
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
- App\Core\Database
- SeasonSimulator
- fantasy/admin.php
- DARTIQO FANTASY – architektura
- App\Safety\SafetyShield
- VerifiedHistoryDataset
- BattleView
- .time
- SyntheticDataset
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
- SecretStore
- UserRepository
- player-games.php
- app-career.php
- public/dashboard.php
- DataAdmin
- .instance
- PriceEngine
- .nowSql
- MatchStats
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
- e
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
- StrikeService
- fantasy/admin/sources.php
- app
- security.php
- App\Fantasy\Progression\TrophyEngine
- .notFound
- same
- PlayerProfileFactory
- ClubLogoAdapter
- .scanVideo
- Scout.php
- CareerQueries.php
- .isSelectable
- .run
- .seasonId
- .media
- DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost
- Provider
- SocialGroupsController
- BlockService
- Router
- App\Core\Application
- FakeCommunity
- SyntheticDataset.php
- FriendNotifier
- .show
- CategoryEngine
- BattleCard
- FcmTokenRepository
- OnlinePresence

## God Nodes (most connected - your core abstractions)
1. `Database` - 276 edges
2. `Request` - 240 edges
3. `fantasy_db()` - 137 edges
4. `f()` - 136 edges
5. `same()` - 114 edges
6. `MessageService` - 103 edges
7. `uuid()` - 98 edges
8. `OnlineMatchRepository` - 97 edges
9. `MessageRepository` - 87 edges
10. `FantasyController` - 87 edges

## Surprising Connections (you probably didn't know these)
- `ADR-F10: Server rozhoduje, klient zobrazuje` --references--> `Clock`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Support/Clock.php
- `ADR‑3: Migrace jen pro kariérní DB` --references--> `CareerMigrator`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/Support/CareerMigrator.php
- `5. API` --references--> `CareerEngine`  [INFERRED]
  CAREER_ARCHITECTURE.md → app/Career/CareerEngine.php
- `Workflow` --references--> `DecisionEngine`  [INFERRED]
  docs/SAFETY_SHIELD.md → app/Safety/Decision/DecisionEngine.php
- `4. Doménové služby` --references--> `GameweekEngine`  [INFERRED]
  docs/fantasy/ARCHITECTURE.md → app/Fantasy/Gameweek/GameweekEngine.php

## Import Cycles
- None detected.

## Communities (313 total, 166 thin omitted)

### Community 0 - "chart.umd.min.js"
Cohesion: 0.02
Nodes (120): addElements(), ai(), an(), ao(), be(), beforeDatasetDraw(), beforeDatasetsDraw(), beforeDraw() (+112 more)

### Community 1 - "social/run.php"
Cohesion: 0.02
Nodes (126): {closure#10}(), {closure#101}(), {closure#103}(), {closure#106}(), {closure#107}(), {closure#108}(), {closure#11}(), {closure#110}() (+118 more)

### Community 2 - "Database"
Cohesion: 0.05
Nodes (13): CareerCalibration, CareerChronicle, CareerRules, CareerWorld, DartiqoStatsReader, SaveGameEngine, SeasonCloser, WorldGenerator (+5 more)

### Community 3 - ".requireUser"
Cohesion: 0.05
Nodes (7): SocialController, SocialMessagesController, SocialWatchController, {closure#19}(), {closure#20}(), {closure#21}(), TournamentController

### Community 4 - "An"
Cohesion: 0.05
Nodes (14): An, bt, dt(), fe(), Ie(), ke(), ks(), Mn() (+6 more)

### Community 5 - "fantasy/run.php"
Cohesion: 0.05
Nodes (81): FixtureProvider, fantasy_db(), {closure#25}(), {closure#11}(), {closure#2}(), {closure#10}(), {closure#100}(), {closure#101}() (+73 more)

### Community 6 - "TournamentEngine"
Cohesion: 0.08
Nodes (5): {closure#1}(), FinanceEngine, {closure#1}(), TournamentEngine, TournamentStages

### Community 8 - "messages.php"
Cohesion: 0.04
Nodes (48): ContentRejectedException, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#24}(), {closure#25}() (+40 more)

### Community 9 - ".all"
Cohesion: 0.05
Nodes (30): CareerJson, CareerController, {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}() (+22 more)

### Community 10 - "safety/run.php"
Cohesion: 0.06
Nodes (17): SettingsEditor, check(), {closure#1}(), {closure#37}(), {closure#43}(), {closure#44}(), {closure#45}(), {closure#46}() (+9 more)

### Community 11 - "SocialMediaStorage"
Cohesion: 0.04
Nodes (30): SocialCareerAchievements, SocialMediaStorage, SocialPhotoStorage, SocialQuotaExceeded, StoryCleaner, StoryRepository, StoryService, CreateContext (+22 more)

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
Cohesion: 0.10
Nodes (6): DartAI, MatchSimulator, {closure#1}(), VisitSimulator, DeterministicRandom, {closure#1}()

### Community 16 - "FriendRepository"
Cohesion: 0.09
Nodes (4): FriendController, FriendController, GameController, FriendRepository

### Community 18 - "va"
Cohesion: 0.08
Nodes (12): _a(), f(), generateLabels(), Hs, initialize(), ki(), Oi(), Si() (+4 more)

### Community 19 - "SocialPayload"
Cohesion: 0.05
Nodes (8): SocialPayload, {closure#4}(), PollType, PostType, ThisOrThatType, {closure#35}(), {closure#50}(), {closure#54}()

### Community 20 - "MessageService"
Cohesion: 0.07
Nodes (12): {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), MessageService, {closure#10}(), {closure#19}() (+4 more)

### Community 21 - "FantasySettings"
Cohesion: 0.09
Nodes (7): DataCache, GameweekReadiness, OpenAiResponsesClient, UsageMeter, FantasySettings, LeaderboardService, 4. Doménové služby

### Community 22 - ".nowSql"
Cohesion: 0.09
Nodes (11): {closure#3}(), PastSeasonImporter, {closure#7}(), {closure#3}(), {closure#4}(), {closure#7}(), {closure#8}(), {closure#9}() (+3 more)

### Community 23 - "DuelService"
Cohesion: 0.11
Nodes (3): DuelRepository, {closure#3}(), DuelService

### Community 24 - "engagement.php"
Cohesion: 0.05
Nodes (13): MessageReactions, {closure#10}(), {closure#11}(), {closure#25}(), {closure#26}(), {closure#27}(), {closure#31}(), {closure#32}() (+5 more)

### Community 25 - "SocialPeople"
Cohesion: 0.09
Nodes (21): SocialNotifications, SocialPeople, StoryLayers, {closure#15}(), {closure#236}(), {closure#237}(), {closure#238}(), {closure#239}() (+13 more)

### Community 26 - "SafetyShield"
Cohesion: 0.09
Nodes (10): ReportService, SafetyMaintenance, {closure#1}(), SafetyShield, {closure#27}(), {closure#28}(), {closure#29}(), {closure#36}() (+2 more)

### Community 28 - "no"
Cohesion: 0.06
Nodes (14): Bo(), buildLookupTable(), configure(), eo(), et(), Fo(), _generate(), _getTimestampsForTable() (+6 more)

### Community 29 - ".transaction"
Cohesion: 0.08
Nodes (9): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), SocialOpponents, {closure#34}(), {closure#41}() (+1 more)

### Community 30 - "FantasySettings"
Cohesion: 0.08
Nodes (6): {closure#1}(), Community, DartiqoCommunity, NotificationService, {closure#1}(), NotificationSweep

### Community 32 - "SocialChallenges"
Cohesion: 0.09
Nodes (7): ChallengeRecorder, MatchAudit, SocialChallenges, SocialMatchReader, {closure#188}(), {closure#189}(), {closure#190}()

### Community 33 - "RankedLeagues"
Cohesion: 0.12
Nodes (3): {closure#2}(), RankedRepository, RankedLeagues

### Community 34 - "SafetySettings"
Cohesion: 0.07
Nodes (6): {closure#1}(), DecisionEngine, ImageInspector, SafetySettings, Severity, SpamGuard

### Community 35 - "CareerDiagnostics"
Cohesion: 0.22
Nodes (4): CareerDiagnostics, {closure#30}(), {closure#53}(), {closure#62}()

### Community 36 - "tactical.php"
Cohesion: 0.07
Nodes (20): TacticalAdmin, {closure#10}(), {closure#12}(), {closure#13}(), {closure#15}(), {closure#20}(), {closure#21}(), {closure#24}() (+12 more)

### Community 37 - "TournamentSettings"
Cohesion: 0.04
Nodes (11): Cache, Extractor, OpenAiClient, ProviderRegistry, FacebookDiscoveryProvider, OpenAIWebSearchProvider, PosterVisionProvider, RSSImportProvider (+3 more)

### Community 38 - "Fantasy"
Cohesion: 0.08
Nodes (9): {closure#9}(), Fantasy, {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}() (+1 more)

### Community 39 - "TournamentRepository"
Cohesion: 0.05
Nodes (11): Distance, Geocoder, Deduplicator, ImportContext, {closure#1}(), ImportPipeline, VerificationEngine, {closure#1}() (+3 more)

### Community 40 - "Clock.php"
Cohesion: 0.05
Nodes (5): {closure#2}(), {closure#6}(), {closure#1}(), {closure#9}(), Clock

### Community 41 - "MessageRepository"
Cohesion: 0.07
Nodes (14): {closure#2}(), {closure#4}(), {closure#6}(), {closure#1}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}() (+6 more)

### Community 42 - "app.js"
Cohesion: 0.05
Nodes (34): aliases, applyServerUser(), appTitles, BASE, currentUser, dashNode, demo, demoTargets (+26 more)

### Community 43 - "f"
Cohesion: 0.16
Nodes (63): {closure#15}(), {closure#24}(), adv_missions(), adv_trophies(), adv_xp(), {closure#1}(), {closure#14}(), {closure#22}() (+55 more)

### Community 44 - "TextNormalizer"
Cohesion: 0.10
Nodes (13): ProfanityFilter, TextNormalizer, API pro aplikaci, CSAM podezření, Dartiqo Safety Shield & Trust Center, Filtr výrazů (Smart Profanity Filter), Nasazení do produkce, OpenAI Moderation API (+5 more)

### Community 45 - "jn"
Cohesion: 0.10
Nodes (10): Fn(), getLabelAndValue(), getMaxOverflow(), jn, $n, parseArrayData(), parseObjectData(), parsePrimitiveData() (+2 more)

### Community 46 - "WatchService"
Cohesion: 0.10
Nodes (3): WatchMatchCard, WatchProviders, WatchService

### Community 47 - ".fetchAll"
Cohesion: 0.05
Nodes (9): {closure#1}(), Divisions, {closure#4}(), GameweekCatalog, PlayerMarket, Scout, TrophyEngine, TacticalStats (+1 more)

### Community 48 - "CreateContext"
Cohesion: 0.03
Nodes (16): AbstractType, AchievementType, ChallengeType, DuelType, FantasyType, FindOpponentType, MatchType, MomentType (+8 more)

### Community 49 - "TeamService"
Cohesion: 0.06
Nodes (20): {closure#12}(), {closure#6}(), Ledger, {closure#3}(), {closure#5}(), {closure#7}(), {closure#6}(), {closure#1}() (+12 more)

### Community 50 - "DiscoveryResult"
Cohesion: 0.05
Nodes (13): DiscoveryResult, {closure#1}(), HtmlText, ApifyProvider, CalendarImportProvider, SearchProvider, SerpAPIProvider, SourceProvider (+5 more)

### Community 52 - "TournamentController.php"
Cohesion: 0.04
Nodes (33): {closure#10}(), {closure#11}(), {closure#13}(), {closure#15}(), {closure#22}(), {closure#23}(), {closure#24}(), {closure#25}() (+25 more)

### Community 53 - "Zt"
Cohesion: 0.09
Nodes (14): Bt(), Ft(), Gt(), It(), jt(), kt(), mt(), qt() (+6 more)

### Community 55 - "TournamentHub"
Cohesion: 0.06
Nodes (7): TournamentCard, TournamentType, tournaments_db(), TournamentShare, JobRunner, Audit, TournamentHub

### Community 56 - "career_db"
Cohesion: 0.14
Nodes (33): career_db(), advanceUntilType(), {closure#10}(), {closure#13}(), {closure#14}(), {closure#16}(), {closure#20}(), {closure#28}() (+25 more)

### Community 57 - "SourceRegistry"
Cohesion: 0.11
Nodes (3): DataOrchestrator, ScopedProvider, SourceRegistry

### Community 58 - "tn"
Cohesion: 0.11
Nodes (6): at(), nn(), on(), sn, tn, w()

### Community 59 - "rs"
Cohesion: 0.08
Nodes (12): ct(), ge(), gs(), ls, ms(), ps(), rs, _s() (+4 more)

### Community 60 - "MatchRepository"
Cohesion: 0.07
Nodes (10): ApiController, DeviceController, LiveMatchController, MatchController, OnlineMatchController, RankedController, LiveController, MatchRepository (+2 more)

### Community 62 - "PlayerStats"
Cohesion: 0.13
Nodes (4): StatsCard, HeadToHead, MatchLogStats, PlayerStats

### Community 64 - "ClubService"
Cohesion: 0.10
Nodes (7): {closure#1}(), {closure#2}(), {closure#3}(), ClubService, ManagerLevel, ManagerXp, XpLedger

### Community 65 - "SocialService.php"
Cohesion: 0.05
Nodes (4): {closure#31}(), {closure#5}(), {closure#9}(), SocialPostTypes

### Community 67 - "n"
Cohesion: 0.10
Nodes (19): a(), aa(), afterDatasetsUpdate(), Di(), Do(), g(), _i(), ko (+11 more)

### Community 68 - "App\Repositories\OnlineMatchRepository"
Cohesion: 0.17
Nodes (11): {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}() (+3 more)

### Community 69 - "App\Controllers\Api\SafetyController"
Cohesion: 0.09
Nodes (4): {closure#5}(), RateLimitedException, RestrictedException, SafetyException

### Community 70 - "CardContext"
Cohesion: 0.08
Nodes (4): AbstractCard, CardContext, MatchResultCard, SystemEventCard

### Community 71 - "RadarAdmin"
Cohesion: 0.08
Nodes (7): {closure#3}(), TournamentAdminController, {closure#4}(), RadarAdmin, {closure#50}(), {closure#51}(), {closure#52}()

### Community 72 - "4. Doménové služby"
Cohesion: 0.05
Nodes (17): {closure#1}(), {closure#3}(), {closure#6}(), {closure#7}(), {closure#8}(), DataProvider, DataValidator, {closure#3}() (+9 more)

### Community 73 - ".count"
Cohesion: 0.05
Nodes (17): SimulationReport, {closure#2}(), {closure#5}(), {closure#8}(), {closure#9}(), TacticalReport, {closure#1}(), LineupOptimizer (+9 more)

### Community 74 - "ContentSnapshot"
Cohesion: 0.04
Nodes (12): AvatarAdapter, BioAdapter, CommentAdapter, ContentAdapter, PostAdapter, ProfileAdapter, ProfileNameAdapter, StoryAdapter (+4 more)

### Community 75 - ".input"
Cohesion: 0.07
Nodes (38): {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#17}() (+30 more)

### Community 76 - ".social"
Cohesion: 0.13
Nodes (13): {closure#6}(), {closure#7}(), KeywordRepository, {closure#26}(), {closure#38}(), {closure#39}(), {closure#40}(), {closure#41}() (+5 more)

### Community 77 - "e"
Cohesion: 0.11
Nodes (12): {closure#1}(), tsc_chart(), tsc_detail(), tsc_here(), tsc_outcome(), tsc_pager(), tsc_severity(), tsc_stat() (+4 more)

### Community 79 - "NewsArticleWriter"
Cohesion: 0.13
Nodes (3): NewsArticleWriter, {closure#2}(), {closure#3}()

### Community 80 - "DartiqoLiveProvider"
Cohesion: 0.09
Nodes (4): DartiqoLiveProvider, UnconfiguredProProvider, WatchProvider, {closure#1}()

### Community 81 - "tournaments/run.php"
Cohesion: 0.09
Nodes (44): Engagement, aiReply(), AssertionFailed, {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#16}() (+36 more)

### Community 82 - "OpenAiWebSearchProvider"
Cohesion: 0.08
Nodes (11): {closure#1}(), MatchContract, OpenAiWebSearchProvider, Schemas, 6. Fáze 0 – Data Feasibility (výsledek), ADR-F9: GPT jen sbírá data, nikdy nerozhoduje, Kontrakt dat, {closure#65}() (+3 more)

### Community 83 - "bn"
Cohesion: 0.13
Nodes (6): bn, dn(), pn(), un(), xn(), Ye()

### Community 88 - "SocialService"
Cohesion: 0.05
Nodes (29): {closure#28}(), SocialService, {closure#14}(), {closure#16}(), {closure#3}(), {closure#32}(), uuid(), {closure#157}() (+21 more)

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
Cohesion: 0.03
Nodes (37): {closure#2}(), {closure#9}(), {closure#1}(), ClubProfiles, {closure#2}(), ShareCards, {closure#1}(), {closure#2}() (+29 more)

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
Nodes (55): {closure#12}(), {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#2}(), {closure#20}() (+47 more)

### Community 99 - ".sendToGroup"
Cohesion: 0.18
Nodes (3): MessageCard, {closure#11}(), {closure#20}()

### Community 100 - "engine"
Cohesion: 0.09
Nodes (36): {closure#1}(), {closure#11}(), {closure#12}(), {closure#19}(), {closure#21}(), {closure#22}(), {closure#23}(), {closure#24}() (+28 more)

### Community 101 - "App\Social\SocialPeople"
Cohesion: 0.06
Nodes (5): {closure#1}(), {closure#2}(), MessageCards, {closure#1}(), {closure#1}()

### Community 102 - "App\Core\Database"
Cohesion: 0.03
Nodes (18): {closure#50}(), JobQueue, JobScheduler, {closure#1}(), {closure#1}(), {closure#8}(), PositionPricing, RewardEngine (+10 more)

### Community 103 - "SeasonSimulator"
Cohesion: 0.12
Nodes (3): ManagerStrategy, {closure#15}(), SeasonSimulator

### Community 104 - "fantasy/admin.php"
Cohesion: 0.15
Nodes (27): audits(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#16}() (+19 more)

### Community 105 - "DARTIQO FANTASY – architektura"
Cohesion: 0.06
Nodes (30): 10. Provoz, 13. Pokročilé funkce (fáze 9), 14. Tactical Five, 2. Rozhodnutí (ADR), 3. ER diagram, 5. API kontrakty, 7. Fáze 1 – Foundation (výsledek), 8. Rizika a otevřené otázky (+22 more)

### Community 106 - "App\Safety\SafetyShield"
Cohesion: 0.10
Nodes (7): ModerationProvider, OpenAiModeration, ProviderRejected, ProviderUnavailable, Testy, FakeModeration, {closure#13}()

### Community 109 - ".time"
Cohesion: 0.10
Nodes (9): {closure#14}(), ForbiddenException, {closure#1}(), Notifier, Facts, {closure#2}(), {closure#14}(), {closure#15}() (+1 more)

### Community 112 - "DartsApiProvider"
Cohesion: 0.08
Nodes (6): BudgetExceeded, DartsApiProvider, ProviderUnavailable, {closure#2}(), {closure#3}(), ResultsFileProvider

### Community 113 - "battles.php"
Cohesion: 0.05
Nodes (10): CheckoutCard, {closure#1}(), CheckoutCoach, CheckoutSolver, {closure#17}(), {closure#13}(), {closure#14}(), {closure#6}() (+2 more)

### Community 114 - "TurnajeOrgProvider"
Cohesion: 0.06
Nodes (3): CsoTerminovkaProvider, ListingProvider, TurnajeOrgProvider

### Community 115 - "FantasyController.php"
Cohesion: 0.08
Nodes (54): {closure#1}(), {closure#10}(), {closure#11}(), {closure#13}(), {closure#14}(), {closure#16}(), {closure#17}(), {closure#2}() (+46 more)

### Community 118 - "ranked-ui.php"
Cohesion: 0.24
Nodes (6): ranked_badge(), ranked_colors(), ranked_emblem(), ranked_palette(), ranked_roman(), ranked_shape()

### Community 119 - "Eo"
Cohesion: 0.12
Nodes (5): Bi(), Ci(), Eo, Fi(), zi()

### Community 120 - "MessageRepository"
Cohesion: 0.06
Nodes (6): {closure#9}(), MessageRepository, MessageRules, SocialPush, {closure#45}(), {closure#63}()

### Community 121 - "CareerWorldTest.php"
Cohesion: 0.07
Nodes (17): {closure#13}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#19}(), {closure#22}(), {closure#23}(), {closure#24}() (+9 more)

### Community 122 - "intro"
Cohesion: 0.20
Nodes (11): career(), chart(), heatmap(), intro(), lobbyRows(), modeDetail(), online(), other() (+3 more)

### Community 124 - "MomentRepository"
Cohesion: 0.09
Nodes (5): MomentController, View, MomentRepository, MomentPayload, MomentStorage

### Community 125 - "WikipediaParser"
Cohesion: 0.08
Nodes (4): WikipediaParser, {closure#4}(), {closure#5}(), {closure#6}()

### Community 126 - "SeasonCalendarImporter"
Cohesion: 0.13
Nodes (10): ConflictResolver, {closure#1}(), SeasonCalendarImporter, 11. Datové zdroje a automatický engine (fáze 2), Administrace `/app/admin/fantasy`, Architektura, CRON, Herní kola z kalendáře (+2 more)

### Community 127 - "SecretStore"
Cohesion: 0.08
Nodes (3): DartConnectApiProvider, SecretStore, {closure#108}()

### Community 128 - "UserRepository"
Cohesion: 0.05
Nodes (7): AuthController, PeopleController, AuthController, ProfileController, Auth, UserRepository, ProfileService

### Community 129 - "player-games.php"
Cohesion: 0.24
Nodes (4): dartiqo_board_shape(), dartiqo_scale_board(), dartiqo_game(), dartiqo_games()

### Community 133 - "DataAdmin"
Cohesion: 0.12
Nodes (4): {closure#3}(), DataAdmin, {closure#110}(), {closure#111}()

### Community 134 - ".instance"
Cohesion: 0.12
Nodes (16): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#8}(), {closure#9}(), AccountActions (+8 more)

### Community 135 - "PriceEngine"
Cohesion: 0.09
Nodes (19): {closure#1}(), PriceEngine, 12. Herní jádro, ekonomika a bodování (fáze 3–4), Bodování, Karty, Odměny, ceny, žebříčky, Rotace, Sestava a přestupy (+11 more)

### Community 136 - ".nowSql"
Cohesion: 0.11
Nodes (4): {closure#1}(), {closure#8}(), LeagueService, FantasyException

### Community 139 - "tournaments/admin/_helpers.php"
Cohesion: 0.09
Nodes (15): {closure#1}(), {closure#3}(), fa_badge(), fa_form(), fa_json(), fa_reason(), tr_ago(), tr_btn() (+7 more)

### Community 140 - "ClubLogos"
Cohesion: 0.18
Nodes (3): ClubLogos, LogoModeration, ShieldLogoModeration

### Community 141 - "career/_helpers.php"
Cohesion: 0.25
Nodes (4): {closure#13}(), career_avatar(), career_label(), career_player_photo()

### Community 143 - "PdcDataImporter"
Cohesion: 0.09
Nodes (8): PdcCatalogAdapter, {closure#1}(), {closure#4}(), PdcDataImporter, 5a. Data a simulační hodnoty, {closure#58}(), {closure#59}(), {closure#60}()

### Community 145 - "Obtížnost kariéry podle úrovně hráče"
Cohesion: 0.29
Nodes (6): Cíl, Na stavitele, Návrh, Obtížnost kariéry podle úrovně hráče, Proč, Přístupy

### Community 146 - "RadarJobs"
Cohesion: 0.16
Nodes (3): BudgetExceeded, RadarJobs, Regions

### Community 148 - "phoneUI"
Cohesion: 0.33
Nodes (6): bars(), phoneUI(), queueScrollComposition(), renderStory(), setScreen(), updateScrollComposition()

### Community 150 - "e"
Cohesion: 0.07
Nodes (21): e(), fa_check(), {closure#2}(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#2}(), {closure#3}() (+13 more)

### Community 151 - "CareerMigrator"
Cohesion: 0.24
Nodes (7): CareerMigrator, {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#3}(), {closure#4}()

### Community 154 - "career.js"
Cohesion: 0.83
Nodes (3): act(), send(), showError()

### Community 161 - "b"
Cohesion: 0.17
Nodes (6): b(), ce(), de, he(), Qs, te()

### Community 171 - "PositionScoring"
Cohesion: 0.12
Nodes (3): MissionEngine, ScoringEngine, PositionScoring

### Community 234 - "groups.php"
Cohesion: 0.04
Nodes (8): {closure#10}(), {closure#14}(), {closure#18}(), {closure#19}(), {closure#6}(), {closure#7}(), {closure#8}(), {closure#9}()

### Community 236 - "ok"
Cohesion: 0.31
Nodes (12): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#8}() (+4 more)

### Community 237 - "App\Core\Request"
Cohesion: 0.08
Nodes (5): FantasyController, {closure#6}(), {closure#7}(), {closure#9}(), SafetyController

### Community 238 - "data.php"
Cohesion: 0.33
Nodes (3): {closure#1}(), {closure#4}(), tr_link()

### Community 239 - "CareerException"
Cohesion: 0.05
Nodes (20): CareerEngine, {closure#10}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#8}(), CareerPhotos (+12 more)

### Community 240 - "MatchEngine"
Cohesion: 0.08
Nodes (12): MatchEngine, OnlineX01, 1. Výchozí stav projektu (analýza), Dartiqo Career – roadmapa, Formát dat pro importér (`dartiqo.pdc/1`), Fáze 1 – Foundation ✅ (tato větev), Fáze 2 – Playable Career ✅, Fáze 3 – Professional World ✅ (+4 more)

### Community 241 - "RankingEngine"
Cohesion: 0.07
Nodes (6): {closure#1}(), CareerStateReader, {closure#2}(), {closure#3}(), QualificationEngine, RankingEngine

### Community 242 - "TournamentEngine.php"
Cohesion: 0.05
Nodes (19): CalendarEngine, {closure#1}(), {closure#3}(), {closure#1}(), {closure#4}(), {closure#5}(), {closure#6}(), SeasonEngine (+11 more)

### Community 257 - "StrikeService"
Cohesion: 0.16
Nodes (3): AuditLog, {closure#1}(), StrikeService

### Community 259 - "app"
Cohesion: 0.12
Nodes (8): FantasyAdminController, SafetyAdminController, app(), asset(), auth(), bot_photo(), load_env_file(), url()

### Community 260 - "security.php"
Cohesion: 0.12
Nodes (8): AssertionFailed, {closure#10}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), sec_parallel()

### Community 261 - "App\Fantasy\Progression\TrophyEngine"
Cohesion: 0.07
Nodes (5): HeadToHead, {closure#13}(), {closure#4}(), {closure#2}(), PremierLeagueFantasy

### Community 263 - ".notFound"
Cohesion: 0.09
Nodes (12): {closure#15}(), {closure#65}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#8}(), {closure#9}(), {closure#1}() (+4 more)

### Community 264 - "same"
Cohesion: 0.15
Nodes (19): {closure#15}(), {closure#17}(), {closure#18}(), {closure#37}(), {closure#55}(), {closure#64}(), {closure#9}(), {closure#11}() (+11 more)

### Community 266 - "PlayerProfileFactory"
Cohesion: 0.09
Nodes (17): PlayerProfileFactory, WorldSeeder, 3. Datový model (fáze 1), 4. Moduly (`app/Career`), 5. API, 7. Provoz, Dartiqo Career – architektura, Career Difficulty Scaling Implementation Plan (+9 more)

### Community 270 - ".scanVideo"
Cohesion: 0.21
Nodes (3): ExternalTools, Ocr, VideoInspector

### Community 285 - "CareerQueries.php"
Cohesion: 0.13
Nodes (4): {closure#11}(), {closure#5}(), {closure#6}(), {closure#8}()

### Community 290 - ".seasonId"
Cohesion: 0.22
Nodes (13): {closure#18}(), {closure#19}(), {closure#28}(), {closure#30}(), {closure#56}(), {closure#57}(), {closure#58}(), {closure#59}() (+5 more)

### Community 291 - ".media"
Cohesion: 0.17
Nodes (7): {closure#10}(), {closure#275}(), {closure#42}(), {closure#60}(), {closure#66}(), {closure#67}(), {closure#68}()

### Community 292 - "DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost"
Cohesion: 0.14
Nodes (13): 1. Ověřená historie – BLOKUJE, 2. Výsledky syntetického modelu (3 semínka × 30 kol × 72 manažerů), 3. Návrhy změn pravidel (k rozhodnutí, NEJSOU zapnuté), 3a. Cenový index v2 (zapnuto), 4. Varianta: kapitál £88M + Major ×1,25 + rotace 4/10 (index v1, 3 semínka), 5. Zátěžový test (2 000 klubů, 3 kola, 8 souběžných procesů), 6. Bezpečnost (bod 29 zadání), 7. Tactical Five (syntetický model, 128 hráčů, 24 kol, 52 manažerů) (+5 more)

### Community 294 - "SocialGroupsController"
Cohesion: 0.23
Nodes (5): {closure#1}(), {closure#10}(), {closure#2}(), {closure#8}(), SocialGroupsController

### Community 298 - "App\Core\Application"
Cohesion: 0.04
Nodes (6): SimulationCommunity, SimulationDatabase, {closure#1}(), {closure#3}(), lt_stats(), {closure#2}()

### Community 302 - ".show"
Cohesion: 0.22
Nodes (8): {closure#30}(), {closure#31}(), {closure#5}(), {closure#17}(), {closure#41}(), {closure#43}(), {closure#45}(), {closure#46}()

## Knowledge Gaps
- **166 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Database` connect `Database` to `UserRepository`, `StrikeService`, `social/run.php`, `fantasy/run.php`, `TournamentEngine`, `PlayerProfileFactory`, `safety/run.php`, `MessageAttachments`, `SocialMediaStorage`, `PdcDataImporter`, `FriendRepository`, `CareerMigrator`, `DuelService`, `App\Safety\Admin\TrustCenter`, `SafetyShield`, `BattleService`, `engagement.php`, `.transaction`, `CareerQueries.php`, `.time`, `TrustCenter`, `RankedLeagues`, `SafetySettings`, `CareerDiagnostics`, `SocialChallenges`, `BlockService`, `Clock.php`, `App\Core\Application`, `OnlineMatchRepository`, `FriendNotifier`, `.fetchAll`, `FcmTokenRepository`, `PushService`, `MatchRepository`, `PlayerStats`, `Application`, `App\Repositories\OnlineMatchRepository`, `App\Controllers\Api\SafetyController`, `ContentSnapshot`, `NewsArticleWriter`, `FriendDossier`, `PlayerXp`, `TournamentEngine.php`, `Closure`, `.fetch`, `App\Social\SocialPeople`, `App\Core\Database`, `DARTIQO FANTASY – architektura`, `groups.php`, `App\Safety\SafetyShield`, `CareerException`, `MatchEngine`, `RankingEngine`, `TournamentEngine.php`, `MessageRepository`, `MomentRepository`, `SocialPeople`?**
  _High betweenness centrality (0.151) - this node is a cross-community bridge._
- **Are the 3 inferred relationships involving `Database` (e.g. with `1. Výchozí stav projektu (analýza)` and `1. Analýza existujícího projektu`) actually correct?**
  _`Database` has 3 INFERRED edges - model-reasoned connections that need verification._
- **Should `chart.umd.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.021507447354904983 - nodes in this community are weakly interconnected._
- **Why does `career_db()` connect `career_db` to `app`, `engine`, `CareerDiagnostics`, `App\Core\Database`, `same`, `.all`, `SocialController.php`, `PdcDataImporter`, `MatchEngine`, `TournamentEngine.php`, `CareerMigrator`, `CareerWorldTest.php`?**
  _High betweenness centrality (0.033) - this node is a cross-community bridge._
- **Are the 134 inferred relationships involving `fantasy_db()` (e.g. with `{closure#50}()` and `{closure#51}()`) actually correct?**
  _`fantasy_db()` has 134 INFERRED edges - model-reasoned connections that need verification._
- **Should `social/run.php` be split into smaller, more focused modules?**
  _Cohesion score 0.019381633594831565 - nodes in this community are weakly interconnected._
- **Why does `Request` connect `.all` to `UserRepository`, `Application`, `.requireUser`, `app`, `.instance`, `Router`, `.input`, `SocialController.php`, `MatchRepository`, `CareerException`, `FriendRepository`, `App\Core\Request`, `MomentRepository`?**
  _High betweenness centrality (0.032) - this node is a cross-community bridge._