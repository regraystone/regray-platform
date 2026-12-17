# Stone project system: build workflow

Dec 17, 2026 · @Regray

This is the path for `regray-platform`, from the project template to launch. The [business process documentation](https://claude.ai/artifact/Gq4wocYia5CP4wFkA8p8ra) says what the system must do. This page says in what order to build it and how.

## The eight phases

| Phase                 | What happens                                                             | Main tool                 | Done when                                                           |
| --------------------- | ------------------------------------------------------------------------ | ------------------------- | ------------------------------------------------------------------- |
| 1. Check the project  | Compare the template with the tech stack and fill in what is missing     | Claude Code               | The app opens in the browser and the first tests pass               |
| 2. Set up the AI      | Install the skills and tell Claude Code how to work on this project      | Claude Code               | Claude Code can explain the process from your documentation         |
| 3. Design system      | Made outside this workflow: the colors, fonts and reusable parts         | Claude Design             | The approved design system is saved in the project as the reference |
| 4. Design the screens | Made outside this workflow: the exact layout of every screen             | Claude Design             | The approved screens are saved in the project as the reference      |
| 5. Build              | Build one small feature at a time, and copy its approved screens exactly | Claude Code               | Each feature works, its tests pass and its screens match the design |
| 6. Test everything    | Follow full orders from first inquiry to final payment                   | Playwright and real staff | Every role finishes its part without help                           |
| 7. Move the data      | Copy Regray’s data, first as a practice                                  | Claude Code               | Totals match in both systems                                        |
| 8. Launch             | Put the system online and switch over                                    | Hosting service           | Regray is read-only and staff work in the new system                |

Phases 3 and 4 are done separately in Claude Design, outside the coding project. The finished designs are the reference for Phase 5, and their exact layout is copied into the real system. Design work can run ahead of the coding, but the screens of a build step must be approved before that step is built.

## Phase 1: Check the project

- [ ] Start Docker, then start the app and prepare the database.
- [ ] Open the app in the browser and sign in with a test account.
- [ ] Ask Claude Code to compare the template with the documentation, using the prompt below.
- [ ] Add what is missing, such as Spatie Permission, Reverb, Socialite or Horizon.
- [ ] Save the project in a private Git repository, and make the first commit.
- [ ] Check that `.env` is not in Git. It holds passwords and keys.
- [ ] Use only test keys for PayMongo, Mapbox, Google and the AI.

```bash
vendor/bin/sail up -d
vendor/bin/sail artisan migrate
vendor/bin/sail artisan test
vendor/bin/sail npm run dev
```

Leave the last command running while you work, and open another terminal for other commands.

Prompt for Claude Code:

```text
Read the documentation in this project. Compare the installed packages
and settings with the "Technology and reuse from Regray" section.
List what is already correct, what is missing and what is different.
Do not change anything yet.
```

### Live updates with Laravel Reverb

Reverb is the WebSocket server. It makes chat messages, notifications and status changes appear without refreshing the page. The React pages listen to it through Laravel Echo.

```bash
vendor/bin/sail artisan install:broadcasting
vendor/bin/sail artisan reverb:start
```

- [ ] Choose Reverb when the installer asks.
- [ ] Open port 8080 for the app in Sail’s Docker Compose file, so the browser can reach Reverb.
- [ ] Keep a queue worker running, because live messages are sent through the queue.
- [ ] Use private channels, so a person receives only the chats and inquiries they may open.
- [ ] Open the app in two browsers and check that a test message appears in both.

### Google sign-in with Laravel Socialite

Socialite connects the “Continue with Google” button to Google’s OAuth sign-in. Fortify still handles email, password and two-factor.

```bash
vendor/bin/sail composer require laravel/socialite
```

- [ ] Create an OAuth client in Google Cloud Console, with the local and live return addresses.
- [ ] Put the client ID and secret in `.env`, and read them in `config/services.php`.
- [ ] Save the Google account in the `social_accounts` table.
- [ ] A new client must still agree to the Terms before the account is made.
- [ ] Accept only an email that Google has verified.
- [ ] If the email already has an account, ask for its password once before connecting Google.
- [ ] Someone with two-factor on still enters their code.

## Phase 2: Set up the AI

1. Install Laravel Boost first. It adds skills for the Laravel packages it finds, such as Wayfinder, Inertia, Tailwind, Fortify, Horizon, Socialite and Echo.
2. When Boost asks about other packages, choose `spatie/laravel-permission`, so its skill is added too.
3. Install the AI skills in the table below.
4. Add the rules below to `AGENTS.md`, outside the part that Boost writes, because Boost replaces its own part when it updates. Claude Code reads this file.
5. Open a new Claude Code session, so the new skills load, and test it with the prompt below.

```bash
vendor/bin/sail composer require laravel/boost --dev
vendor/bin/sail artisan boost:install
```

Choose Sail when Boost asks, so its database tools can reach PostgreSQL.

### Install the AI skills

| Skill         | What it is for                               | When to use it                                                |
| ------------- | -------------------------------------------- | ------------------------------------------------------------- |
| Superpowers   | Planning, test-first coding and debugging    | Every feature in Phase 5                                      |
| Playwright    | Testing the system in a browser              | Phases 5 and 6                                                |
| UI UX Pro Max | Styles, colors, fonts and layout rules       | Phases 3 and 4 only, so it does not change an approved layout |
| Ponytail      | Simpler code, by reusing what already exists | Phase 5                                                       |
| Claude-Mem    | Remembering earlier work sessions            | All phases                                                    |

Run these in the terminal, from the project folder:

```bash
claude plugin install superpowers@claude-plugins-official --scope project

claude plugin marketplace add nextlevelbuilder/ui-ux-pro-max-skill
claude plugin install ui-ux-pro-max@ui-ux-pro-max-skill --scope project

claude plugin marketplace add DietrichGebert/ponytail
claude plugin install ponytail@ponytail --scope project

npm install -g --prefix ~/.local @playwright/cli@latest
playwright-cli install --skills

npx claude-mem install --ide claude-code --provider claude --runtime worker
npx claude-mem telemetry disable
```

- `--scope project` keeps a skill in this project only. Claude-Mem works in every project on the computer.
- Keep Claude-Mem’s cloud sync off, so work notes stay on the computer. It uses the developer’s own Claude plan to write its notes.
- When the designs are approved, turn off UI UX Pro Max with `claude plugin disable ui-ux-pro-max@ui-ux-pro-max-skill --scope project`.
- Not installed: GSD Core and Browser Use, because Superpowers and Playwright already do their work, and Impeccable and Taste, because one design skill is enough. Graphify can be added when there is more code.

Rules for `AGENTS.md`:

```text
# Project rules
- The business process is in docs/system-documentation.md. Read the part
  for the feature before planning it.
- The approved designs are in docs/designs. Copy their layout exactly:
  same sections, order, spacing, colors, fonts, wording and icons.
- Do not redesign, improve or simplify a screen.
- The documentation decides the rules. The design decides the look.
  If they disagree, or a design is missing, stop and ask.
- Build one feature at a time, following the build order.
- Check permissions on the server for every action, not only on the page.
- The Administrator can open, change and approve everything. Every other
  role can give only its own approvals.
- Every approval gate needs a recorded approval, under the name of the
  person who really gave it. Steps stay in order.
- Every change to a status, payment, stock or approval writes to the
  audit log in the same database transaction.
- Use the table and column names in the data model section.
- Every feature needs tests for who can do it and who cannot.
- Never use real client data on a local or test system.
```

Prompt to test it:

```text
Using the documentation, explain what happens after a client approves a
quotation, up to the job order. Name the role, the status and the
approval for each step.
```

The answer should name Accounting, then the Records Coordinator, then the Operations Coordinator. If it does not, check the file path in `AGENTS.md`.

## Phase 3: Design system (made outside)

Make this once in Claude Design, before the first screen. Nothing in the coding project changes yet.

1. Collect the logo, brand colors, fonts and a few product photos.
2. In Claude Design, make the design system from them, with the parts in the list below.
3. Check it on a phone and on a computer, then approve it.
4. Save it in the project as the reference, as shown at the end of Phase 4.

The parts this system needs:

- Buttons, form fields, file upload, search, tables and filters
- Status labels for every inquiry, payment, lead and booking status, with a fixed color for each group
- Product card, project card, quotation card, payment card and chat message
- Approval box with Approve, Return and a reason
- Timeline for the history of an inquiry
- Calendar with bars for projects and installers
- Address picker with a map
- Pages for empty, loading, error and “you cannot open this”

## Phase 4: Design the screens (made outside)

Design every screen in Claude Design, using the design system. Follow the order below, so the screens of the next build step are always ready first.

| Build step                | Screens to design                                                                                                             |
| ------------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| 1. Foundation             | Register, sign in, two-factor, Terms, account and security, notifications, staff accounts and roles, audit log                |
| 2. Products and stock     | Home, brands, stone and furniture pages, catalog management, price list, inventory, preorders                                 |
| 3. Leads and inquiries    | Saved items and folders, addresses, inquiry form, inbox and group chat, lead list, inquiry page, showroom booking, site visit |
| 4. Quotations             | Quotation editor, AI draft, quotation letter, owner’s approval list, client’s quotation page, revision                        |
| 5. Payments               | Payment request, pay online, record a payment, refund, order check                                                            |
| 6. Operations             | Job order, installers and their materials list, material release, schedule calendar, project progress, balance                |
| 7. Points, AI and reports | Points page, AI assistant, reports                                                                                            |

For each screen:

1. Start the design in Claude Design.
2. Give it the prompt below, with the matching part of the documentation.
3. Check it with one person who has that role, and change it until they approve it.
4. Save the approved version as the reference.

```text
Design the [screen name] for the [role] using our design system.
What this person does here: [paste the part of the documentation].
Show the phone and computer versions.
Include the empty, loading, error and no-permission versions.
Use only the statuses and roles in the text. Do not add features.
```

A screen is ready to build when:

- [ ] It uses only statuses, roles and actions from the documentation.
- [ ] The main action is easy to find on a phone.
- [ ] It shows who the inquiry is waiting for.
- [ ] A client never sees anything internal, such as For approval or the job order.

### Save the design as the reference

1. Open the menu under the design’s name and choose **Hand off to Claude Code**.
2. Keep a copy in the project, in a folder for its build step, such as `docs/designs/3-inquiries/inquiry-form`.
3. Add a picture of the phone version and the computer version, so the finished page can be compared with it.
4. Commit it to Git. If the design changes later, replace the copy before changing the code.

## Phase 5: Build one feature at a time

Repeat these steps for every feature. Keep each feature small, about one to three days of work.

1. **Branch.** Make a new Git branch for the feature.
2. **Plan.** Ask for a plan first, and read it before any code is written.
3. **Database.** Make the migrations, models and test data.
4. **Rules.** Build the actions on the server, with permissions, approval gates and the audit log.
5. **Tests.** Test who can do it, who cannot, and what happens when a step is missing.
6. **Screen.** Copy the exact layout of the approved design, then replace its sample text with real data and connect its buttons.
7. **Notifications.** Add the in-app and email messages for that feature.
8. **Check.** Open the page in a phone size and a computer size, and compare it with the design side by side.
9. **Review and merge.** Read the changes, run all tests, then merge.

Prompt to plan a feature:

```text
We are building: [feature], step [number] of the build order.
Read its part in the documentation: the stage, statuses, permissions,
notifications and tables. Open its designs in docs/designs/[folder].
Write a plan with the migrations, actions, pages and tests.
List anything unclear, and anything where the design and the
documentation disagree. Do not write code until I approve the plan.
```

Prompt to build a screen from its design:

```text
Build this page from docs/designs/[folder]. Copy the layout exactly, for
phone and computer. Use our shared components and the design system's
colors, fonts and spacing. Replace the sample text with real data.
Do not add, remove or move anything. When done, take screenshots with
Playwright, compare them with the design and fix every difference.
```

Prompt to check a finished feature:

```text
Compare this feature with the documentation. Check the roles, statuses,
approval gates, notifications, audit log and emails. Try to skip each
gate as every role. List what does not match, with the file and line.
```

### Features in order

| Step                      | Features, from first to last                                                                                                                                                                      |
| ------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1. Foundation             | Roles and permissions · sign-in and two-factor · Google sign-in with Socialite · Terms and email switch · files · audit log · live notifications with Reverb                                      |
| 2. Products and stock     | Brands and products · services and their questions · price list · stock and movements · public website                                                                                            |
| 3. Leads and inquiries    | Clients and addresses · inquiry with one to five projects · leads and claiming · team chat with Reverb · qualify, assign and group chat · showroom booking · site visit · saved items and folders |
| 4. Quotations             | Quotation with items and payment terms · quotation letter · owner approval and backup · client approval · revisions · AI draft                                                                    |
| 5. Payments               | Payment requests · in-person payments · PayMongo · stock reservation · order check · refunds · payment changes after a revision                                                                   |
| 6. Operations             | Job order · installers and their materials list · material release and preorders · schedule and client approval · progress and completion · balance                                               |
| 7. Points, AI and reports | Loyalty points · reports · AI analytics                                                                                                                                                           |

Before the first feature, turn the design system into code: the colors, fonts, spacing and shared parts. Every screen then uses the same parts as the design.

At the end of each step, show it to the people who will use it before starting the next one.

### Rules while building

- If a rule must change, change the documentation first, then the code.
- If a layout must change, change the design first, save the new copy, then change the code.
- Start a new Claude Code session for each feature, so old details do not mix in.
- Do not merge when a test fails.
- Commit small changes often, so a mistake is easy to undo.
- Keep new ideas in a list for later. Do not add them in the middle of a feature.

## Phase 6: Test everything

Run these full orders on a test system with made-up clients. Automate them with Playwright, then let real staff try them.

- [ ] A normal order: inquiry, quotation, initial payment, installation, Completed, balance
- [ ] Full payment at the start, with loyalty points used
- [ ] A preorder stone that arrives late
- [ ] Finished furniture bought from a brand, which never enters the inventory
- [ ] Three projects in one inquiry, finished on different days
- [ ] A quotation returned by the owner, then a change asked by the client
- [ ] A correction after payment, once with a higher total and once with a lower total
- [ ] A delivery-only order and a pickup order
- [ ] A client with no account, with approvals recorded by the Records Coordinator
- [ ] A cancelled order with a refund
- [ ] A failed online payment, and a PayMongo message that arrives twice
- [ ] The owner is away and the named backup approves
- [ ] Two people claim the same lead, or release the same slab, at the same time
- [ ] Every role tries to open pages and skip approvals it has no permission for

## Phase 7: Move the data

1. Write the import so it can run many times without making duplicates.
2. Practice on a copy of Regray’s database, never on the live one.
3. Compare the number of clients and inquiries, the total payments and the points in both systems.
4. Open 20 inquiries in both systems and compare them by eye.
5. Fix the differences and practice again until everything matches.
6. Count the stock and enter the price list, because Regray has neither.

## Phase 8: Launch

Before launch day:

- [ ] Choose the hosting. It needs PHP, PostgreSQL 17, Redis, background workers, private file storage, and a way to keep Reverb always running behind a secure address.
- [ ] Set up daily backups and restore one as a test.
- [ ] Set up error alerts.
- [ ] Add the live keys on the server only, and make one small real payment and refund.
- [ ] Add the live website address to the Google OAuth client, and test Continue with Google.
- [ ] Check that chat and notifications arrive live on the real website.
- [ ] Have the lawyer and the Data Protection Officer approve the three policy pages.
- [ ] Create the staff accounts, and choose the Records Coordinator and the owner’s backup.
- [ ] Train each role on its own screens.

On launch day:

1. Choose a quiet day, and tell staff and clients ahead of time.
2. Make Regray read-only and take a full backup.
3. Run the final import and compare the totals again.
4. Point the website address to the new system.
5. Follow one real inquiry from start to finish.
6. If something serious fails, point the address back to Regray and turn off read-only. Decide this before clients start using the new system.

For the first two weeks, check errors, failed payments and unsent emails every day. Keep Regray read-only until Accounting confirms that the records match.

## Start here

- [ ] Finish the Phase 1 checklist.
- [ ] Install Boost and the AI skills in Phase 2.
- [ ] In Claude Design, make the design system and the screens for step 1, then save them in the project.
- [ ] Turn the design system into code, then build the first feature: roles and permissions.
