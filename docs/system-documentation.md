# Stone project system: business process documentation

Dec 16, 2026 · @Regray

This system takes a stone project from first inquiry to completed installation, with one role responsible for each step. It replaces Regray, follows the new business flow and reuses what already works there.

## Scope

- **Included:** leads, chat, showroom booking, saved products and addresses, inquiries for stone and furniture, preorders for stone, quotations, payments, refunds, job orders, inventory, installers, scheduling, loyalty points, AI drafts and analytics, email notifications, the audit log, the public website with its terms and policies, and moving the data over from Regray
- **Not in the first version:** after-sales, including Regray’s backlog and back jobs, refunds for preorders cancelled after payment, custom slab sizes, and a login for installers

## End-to-end flow

An inquiry passes through thirteen steps and ten staff roles. The owner approves every quotation before the client sees it, and operations starts only after payment and order verification. The client approves the quotation and the schedule, then pays the remaining balance when the Project Coordinator marks the work as completed.

_Diagram: Thirteen steps and one owner gate, from first contact to final payment (end-to-end flow · 13 steps)_

Each step unlocks the next one, so a role can act only when the inquiry has reached its stage.

## Roles

Eleven business roles share the process, plus a system administrator. This is the full list of roles. Each person signs in with their own account, and each role sees only the inquiries and actions it needs. The Administrator is the exception, with full control of the whole system.

The "sales accounting manager" is named **Records Coordinator** here. This role checks the whole order before operations starts.

| Role                     | Responsibility                                                                                                                                                                       | Hands over to                                                       |
| ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------- |
| Client                   | Chats, books showroom visits, sends inquiries and preorders, negotiates, approves quotations and schedules, pays                                                                     | Marketing (new inquiry), Accounting (after approving the quotation) |
| Marketing                | Claims leads, records inquiries for clients, tracks each lead to qualified or lost, assigns sales and draftsman, books and assigns showroom visits                                   | Sales and Draftsman                                                 |
| Sales                    | Negotiates in the group chat, updates the inquiry status, books site visits, uploads quotations and revisions, approves showroom bookings                                            | Owner                                                               |
| Draftsman                | Chats with the client and Sales in the group chat, answers technical questions there, and goes to the site visit with Sales                                                          | Sales                                                               |
| Owner                    | Approves or returns every quotation and revision before the client sees it, approves refunds                                                                                         | Client                                                              |
| Accounting               | Sends a billing statement for each step of the quotation's payment schedule, records each payment with its invoice, pays refunds                                                     | Records Coordinator                                                 |
| Records Coordinator      | Checks the quotation and payments, adds a note for operations if needed, approves the order, records approvals a client gives outside the app                                        | Operations Coordinator                                              |
| Operations Coordinator   | Creates and uploads the job order                                                                                                                                                    | Installation Coordinator                                            |
| Installation Coordinator | Manages the installer list, checks installer schedules, assigns one installer to the inquiry, lists the materials they need                                                          | Supply Operations                                                   |
| Supply Operations        | Manages the inventory, records preorders that arrive, releases the project's materials                                                                                               | Project Coordinator                                                 |
| Project Coordinator      | Schedules the delivery and target dates, updates project progress to completion                                                                                                      | Accounting                                                          |
| Administrator            | Has full control: can open, change and approve everything. Also manages staff accounts, roles, catalog, holidays and settings, moves claimed leads, links client records to accounts | None                                                                |

Installers are records managed by the Installation Coordinator. They have no login in this version.

Marketing, Sales and Draftsman are assigned to an inquiry by name. The other staff roles share one work list, so any user with that role can take the next step when a colleague is away. The Administrator can replace an assigned sales person or draftsman, with a reason, and the new person joins the group chat.

## Stage 1: Lead and inquiry

An inquiry starts with the client or with Marketing, and Marketing claims the lead in both cases.

### Ways in

| Entry point        | What happens                                                                                  | Who claims it                               |
| ------------------ | --------------------------------------------------------------------------------------------- | ------------------------------------------- |
| Public Regray chat | The client signs in and messages the Regray team inbox. A lead opens on the first message.    | Any Marketing user, by claiming the chat    |
| Inquiry form       | The client sends an inquiry without chatting first. It enters the unclaimed list.             | Any Marketing user, by claiming the inquiry |
| Showroom booking   | The client books a showroom visit. If they have no lead yet, one opens in the unclaimed list. | Any Marketing user, by claiming the lead    |
| Outside the app    | Marketing records a walk-in, phone, email or social media inquiry for the client.             | The Marketing user who records it           |

### Claiming

1. Every Marketing user sees unclaimed chats, inquiries and showroom bookings.
2. The first to claim becomes the lead owner, and the claim locks for everyone else.
3. If the client already has a claimed lead, a new inquiry or showroom booking goes to the same lead owner.
4. Only the Administrator can move a claimed lead to another Marketing user, with a reason. Its inquiries, bookings and chats move with it, and both Marketing users are notified.
5. Marketing can create the inquiry from the chat, or ask the client to send the form.

### The Leads page

- **Needs action** is at the top. It shows the user's own showroom visits that need a sales person, the soonest first, then the unclaimed leads. The section hides when nothing waits.
- The Administrator has the same page with **Every lead**: the claimed leads of all Marketing users, with the lead owner. They can do what the lead owner can on each one, such as qualify it or book a visit, and the lead owner stays the same. Only the lead owner opens the client’s own chat. Others open the group chat.
- A new lead who booked a showroom visit is claimed first. Its card then changes to a visit that needs a sales person. If a sales person declined, the card shows who and why.
- **Claimed by you** lists the user's own leads, with the inquiry, the date they claimed it and the lead status. They can search, filter by status, and sort by the newest or oldest claim.
- The number beside Leads in the menu counts the unclaimed leads and the user's own visits that need a sales person.

### What an inquiry contains

One inquiry holds one to five projects at the same site, such as a kitchen counter, a lobby wall and a dining table. The client enters the site details once, then adds each project.

| Shared by the whole inquiry                                                 | Entered for each project                                                     |
| --------------------------------------------------------------------------- | ---------------------------------------------------------------------------- |
| Client name, contact details and company                                    | Project name                                                                 |
| Site address, picked from the client’s saved addresses, or pickup           | Service, such as flooring or countertop                                      |
| Property type                                                               | Stones or furniture, with size, thickness, finish, edge profile and quantity |
| Target date                                                                 | Preferred brands, or a request for Regray to recommend a stone               |
| Source: chat, form, showroom booking, walk-in, phone, email or social media | Notes                                                                        |
|                                                                             | Files: drawings, site photos and reference images                            |

- All projects in an inquiry share one sales person, draftsman, group chat, quotation, payment, job order and inquiry status.
- Work at a different site needs a separate inquiry.
- Projects can be added or removed until the client approves the quotation, as long as one remains. After that, the client cannot edit the inquiry.
- The inquiry takes the name of its first project and shows how many more it has.

### The inquiry form

The inquiry form works as Regray’s Inquire page does. The client’s form and Marketing’s record-inquiry form ask the same questions. It has two steps: **Your request**, then **Review and send**. Each question opens after the one before it is answered.

What a service asks is data, not code. The Administrator decides it on the Services pages (see Catalog administration), and the form reads it from there.

**For each project, in this order:**

| Question                     | What the client sees                                                                                                                               | Rules                                                                                                                                                                                                                             |
| ---------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Which brands would you like? | The active brands, and **No preference**                                                                                                           | At least one brand, or No preference. No preference saves no brands                                                                                                                                                               |
| What do you need?            | The service types as picture cards, then the services of the one picked, each with its description and what it includes                            | A service that asks which application shows a third choice: the applications of its own service type, such as Flooring or Wall Cladding                                                                                           |
| Which stones?                | The active stones of the brands picked, limited to the stone types the service (or its application) is made from, with search and a filter         | Skipped for a service that needs no stones, such as Installation Only. The client can pick stones, or ask Regray to recommend one. The same stone can be added again with another finish or edge. Up to 20 stone rows per project |
| Each stone row               | The stone-row questions of the service, such as pieces, slab size, thickness, edge profile and finish                                              | Each row lists only the sizes, thicknesses, finishes and edge profiles its own stone comes in. **Backlit?** is asked only when the service offers it and the stone’s type can be backlit                                          |
| Other details                | The project questions of the service, such as table shape, base design and number of seaters, then **Anything else we should know?** and the files | Required questions must be answered. Notes up to 1,000 characters. Up to 10 files per project, PDF, PNG, JPG or JPEG, 10 MB each                                                                                                  |

A project is named after its service and application, such as “Slab Supply and Installation · Flooring”. The client can rename it on Review, up to 100 characters. An inquiry holds up to five projects.

**Once for the whole inquiry, after the projects:**

| Question                         | Asked when                                                             | Rules                                                                                                                                                           |
| -------------------------------- | ---------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Residential or commercial?       | At least one project’s service asks it. The furniture services do not. | Picture cards                                                                                                                                                   |
| When do you need it?             | Always                                                                 | No earlier than today plus the longest lead time of the projects’ services, and no later than two years ahead. Each service’s date line shows under it          |
| How would you like to get it?    | At least one project is delivered or picked up, not installed          | Delivery or Pickup. The delivery line of each service shows under Delivery                                                                                      |
| Installation or delivery address | A project is installed there, or the rest is delivered                 | Picked from the client’s saved addresses, or a new one. It is called the installation address when any project is installed, and the delivery address otherwise |

**Review and send** shows every project and the site before the client sends it. The client can leave and come back, because the form keeps their draft on that device.

#### What each service asks

These are carried over from Regray as they are. A stone-row question is answered once per stone. A project question is answered once for the project.

| Service type                 | Service                      | Stones | Reaches the client | Asks                                                                                           |
| ---------------------------- | ---------------------------- | ------ | ------------------ | ---------------------------------------------------------------------------------------------- |
| Natural Stone & Installation | Slab Supply Only             | Yes    | Delivery or pickup | Pieces, slab size, thickness, edge profile (optional), finish                                  |
|                              | Slab Supply and Installation | Yes    | Installed          | Which application, then pieces, slab size, thickness, edge profile, finish                     |
|                              | Installation Only            | No     | Installed          | Which application                                                                              |
| Application                  | Wall Cladding                | Yes    | Installed          | Finish, bookmatch (optional)                                                                   |
| Application                  | Countertop and Backsplash    | Yes    | Installed          | Edge profile, finish, fascia                                                                   |
| Application                  | Flooring                     | Yes    | Installed          | Finish                                                                                         |
| Application                  | Staircase                    | Yes    | Installed          | Edge profile, finish                                                                           |
| Application                  | Kitchen Islands              | Yes    | Installed          | Edge profile, finish, waterfall effect                                                         |
| Application                  | Lavatories                   | Yes    | Installed          | Edge profile, finish                                                                           |
| Application                  | Reception Area               | Yes    | Installed          | Edge profile, finish, bookmatch (optional)                                                     |
| Custom Stone Furniture       | Center Tables                | Yes    | Delivery or pickup | Table shape, center table base design, furniture size, number of seaters, edge profile, finish |
|                              | Side Tables                  | Yes    | Delivery or pickup | Table shape, side table base design, furniture size, number of seaters, edge profile, finish   |
|                              | Dining Tables                | Yes    | Delivery or pickup | Table shape, dining table base design, number of seaters, edge profile, finish                 |
|                              | Other Customized Furniture   | Yes    | Delivery or pickup | Furniture size, finish                                                                         |

- Every service with stones offers **Backlit?** for a stone whose type can be backlit.
- An application is asked under Slab Supply and Installation or Installation Only, never offered as a service of its own. Its questions and stone types are asked in place of the service’s, and each stone row still asks what the service asks.
- The furniture services do not ask residential or commercial. They have a lead time of 5 days, and this delivery line: “Pieces that are ready are delivered within 5 to 7 days. Custom designs take longer; we will confirm the timeline in your quotation.”
- Every question listed is required unless marked optional.

#### The questions and their answers

| Question                 | Answered  | Answer                                                                                                                                                |
| ------------------------ | --------- | ----------------------------------------------------------------------------------------------------------------------------------------------------- |
| How many pieces?         | Stone row | A number from 1 to 9,999                                                                                                                              |
| Slab size                | Stone row | One of the stone’s sizes, or **Custom size**: any width × length with its unit                                                                        |
| Thickness                | Stone row | One of the thicknesses the chosen size comes in. A stone with none shows “To be advised by Regray”                                                    |
| Edge profile, Finish     | Stone row | The active edge profiles and finishes of the stone’s type, as picture cards, with their “advise me” choice                                            |
| Project area (sqm)       | Project   | A suggestion (1, 2, 5 or 10), or **Custom area**. No service asks it yet                                                                              |
| Furniture size           | Project   | A suggestion (60 × 60 cm up to 150 × 150 cm), or **Custom size**                                                                                      |
| Number of seaters        | Project   | 6 (0.9 m × 1.8 m), 8 (1.0 m × 2.2 m), 12 (1.2 m × 2.8 m), or **Custom number**                                                                        |
| Table shape              | Project   | Rectangular, Round, Oval, Square, Rounded Rectangle, Organic / Freeform, Custom Shape, Not sure yet, advise me                                        |
| Center table base design | Project   | Sphere Accent Pedestal, U-Base, Half Moon, Custom Design, Not sure yet, advise me                                                                     |
| Side table base design   | Project   | C-Legs V1, C-Legs V2, Cylindrical Pedestal, Hourglass V2, Custom Design, Not sure yet, advise me                                                      |
| Dining table base design | Project   | Diamond, Close Cage, Tubular V1, Tubular V2, X-Base V1, X-Base V2, Clover V1, Clover V2, Y-Base, Hourglass V1, Custom Design, Not sure yet, advise me |
| Waterfall effect, Fascia | Project   | Yes or no                                                                                                                                             |
| Bookmatch                | Project   | No bookmatch, Vertical, Horizontal, Custom layout                                                                                                     |

- Each table service has its own base design question, so a dining table never offers a side table’s base. A choice can also be limited to some services. A choice with no services is offered by every service that asks its question.
- A question whose choices have pictures shows them as picture cards. The description of a choice shows once it is picked.
- A **custom** choice, such as Custom Shape, asks the client to describe it. An **advise me** choice, such as “Not sure yet, advise me”, asks Regray to recommend one.
- A table shape decides how the size is asked: as a diameter for Round, and as width × length for the others.
- A number or text question with suggestions takes any other value through its own answer, such as Custom number.

### Preorder

An item becomes a preorder when the stone is not available in the quantity requested.

There are two types of furniture:

- **Made by Regray:** made for the project from stone. It is never a preorder itself, but its stone can be.
- **Returned:** a finished piece that came back from an order and can be sold again. It is sold from stock and is never a preorder. Regray does not buy ready-made furniture to resell.

How a preorder works:

1. The form shows the availability of each stone and marks it **Available to order** when stock is short. Staff call this a preorder.
2. One inquiry can mix in-stock and preorder items.
3. Sales confirms the expected arrival and price in the quotation.
4. The inquiry waits at material release until the item arrives. Ordering the item from its supplier happens outside the system, and nothing about that order is entered here. If the arrival date changes, Supply Operations enters the new date and the reason, and the system notifies Sales and the client.
5. When the item arrives, Supply Operations records it on the order in Material release. There is no separate page for preorders. When a stone arrives, Supply Operations adds it to the inventory, reserved for that inquiry. It is then released like any other stock. When only some of the slabs arrive, Supply Operations records how many, and the rest still waits.

### Clients without an account

All users sign in, so a client with no account cannot act in the system. Marketing creates a client record without a login, Sales notes the client's replies and cancels the inquiry for them if they ask, and the Records Coordinator records their approvals with proof attached. When the client registers with the same verified email or phone, the Administrator links the record to the new account.

Before a new client is saved, the system checks their phone and email. If they are already on file, it offers the existing record, so one client never has two leads.

## Stage 2: Qualification and group chat

Marketing decides whether the lead is qualified or lost. A qualified lead gets a sales person, a draftsman and its own group chat.

1. Marketing follows up and keeps notes on the lead.
2. Marketing marks it **Qualified**, or **Lost** with a required reason.
3. On Qualified, Marketing picks one sales person and one draftsman for the inquiry.
4. Marketing creates the group chat. The client, the sales person and the draftsman join it. The lead owner stays in it as a reader.
5. The inquiry status moves to **Negotiation**.

Marketing decides this for each inquiry. A client keeps one lead and one lead owner, so a lost inquiry does not block a later one. A lead that started in the chat or with a booking needs an inquiry before it can be qualified.

### Group chat rules

- One group chat per inquiry. A client with three inquiries has three group chats. Projects in the same inquiry share one chat.
- Sales and the client negotiate there. The draftsman chats with the client there, and answers drawing, measurement and technical questions. They attach nothing to the quotation and approve nothing.
- The owner can read every group chat. The lead owner can read the chats of their own leads.
- Messages support text, images, files and read receipts.
- Staff join the chat when their part of the inquiry starts, and can send messages. The Accounting user who sends the first billing statement joins then. After the initial payment, the Records Coordinator who approves the order check joins. The Operations Coordinator who saves or submits the job order joins then. The Installation Coordinator who assigns the installer or submits the materials list joins then. The Project Coordinator joins the same way, when their own step starts. Supply Operations never joins, because releasing materials needs nothing from the client. They message their team in the staff chat instead. The system posts who joined.
- The system posts cards for site visits, quotations, billing statements, payment reminders, receipts, schedules and status changes.
- A card never shows a quotation the owner has not approved.
- A client with no account has no group chat. Sales logs the negotiation as notes on the inquiry.
- When that client registers and the Administrator links the record to the account, each of their qualified inquiries that is not completed or cancelled gets its group chat, with the client, the sales person and the draftsman in it, and the lead owner as a reader. The lead owner is told, and points of the account go to the record. If the account has already started its own chat or inquiry, or both have points, they cannot be linked.
- The chat stays open for a year after the inquiry is completed or cancelled, so the client can still write about the warranty or an aftercare question. After that everyone can read it, but nobody can write in it.

### Chat cards

The system posts three types of message, so the client and the team can follow the inquiry from the chat.

- **A card** for something the client may act on or keep. It always shows how that thing stands now, so its badge and buttons change after it is posted.
- **A status card** each time the inquiry status or the payment status changes. It shows the old and new status as the client sees them, and who set it. It never shows the reason, because staff write it for the team.
- **A line** when someone joins the chat.

| Chat       | Cards                                                                                                                                                                                                            |
| ---------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Team chat  | Inquiry sent, updated, cancelled by the client, or closed by Regray when the lead is lost. Showroom visit booked, confirmed, changed, attended, cancelled, not attended or expired                               |
| Group chat | Site visit to confirm, another date asked, moved or confirmed. Quotation and revision. Billing statement, payment reminder, payment received or corrected, refund paid. Schedule to approve, changed or approved |

- The team chat carries the cards of a client's inquiries and showroom visits until an inquiry has its own group chat. From then on, that inquiry's cards go to its group chat.
- A lost lead's card says only that Regray closed the inquiry. Marketing's reason stays inside the team.
- A schedule card shows the delivery, the day everything is done, and whether it waits for the client, is approved, got another date asked or was replaced by a newer one.
- The client sees a card's buttons, such as Confirm visit, Approve quotation, Pay online and Approve schedule. Staff see the same cards without them.
- A client with no account has no chat, so nothing is posted for them.

### Site visit

A site visit is for checking and measuring the client’s site before the quotation. An inquiry that does not need one skips it.

Only the sales person assigned to the inquiry books it, so a visit can be booked only after Marketing qualifies the inquiry and assigns Sales, and only during the negotiation. Marketing, the draftsman and the client cannot book one.

1. Sales books the date, time and duration. The site address and map pin come from the inquiry. The system posts the visit as a card in the group chat.
2. The client confirms the visit in a window over their calendar, or asks for another date there, with the date and time they prefer and a reason. The visit goes ahead only after the client confirms.
3. The client, Sales and the draftsman are reminded before the visit.
4. The sales person and the draftsman assigned to the inquiry go to the site together, and the draftsman takes the measurements.
5. After the visit, Sales moves the inquiry to **Site visited**.

- If Sales changes the date or time, the client confirms again. When the client asked for another date, the form starts on the one they prefer.
- If a confirmed visit did not happen, Sales cancels it or changes its date, with a reason. It stays on their list until they do one of these or mark it as visited.
- For a client with no account, the Records Coordinator records the confirmation, with proof.

## Stage 3: Quotation and approval

The owner approves every quotation, including revisions, before the client can see it. Approval is what moves the inquiry to **Quoted**.

_Diagram: Only an approved quotation crosses to the client (quotation approval · the first quotation and every revision follow the same path)_

### Rules

- Sales creates the quotation from an AI draft or uploads a finished file. Both need a total amount and the payment terms.
- One quotation covers every project in the inquiry. Each project has its own section and subtotal, and the client approves them together.
- A quotation has no drawings attached. Anything the draftsman wants to show the client goes in the group chat.
- The quotation shows the items, discount, delivery and installation fees, 12% VAT, loyalty points used, the total and the payment terms.
- The payment schedule is decided for each quotation. Sales enters its steps in order, each with a name, such as Initial payment, Upon delivery or After completion, and a percentage or an amount. The first step is the initial payment, up to full payment. The last step is always what is left of the total. The owner and the client approve the schedule together with the quotation.
- A schedule can have one step (full payment), two steps (initial payment, then the rest after completion), or more for progressive payments.
- No percentage is fixed in the system. The quotation letter prints the schedule entered for that quotation under Payment Scheme. Changing the schedule after the client approves needs a new revision.
- A quotation is valid for 30 days unless it states another period. An expired quotation cannot be approved, so Sales sends a new revision.
- Only one quotation waits for the owner at a time.
- The owner must give a reason when returning a quotation. Sales corrects it and submits again.
- When the owner is away, the backup that the Administrator has named can approve. Only the Administrator names the backup, and for which dates; the owner cannot. The Administrator can approve at any time.
- The Administrator’s Approvals page lists every quotation, refund, order check and client’s answer that waits, and each can be answered there.
- A revision gets a new number (R1, R2, R3). Older versions stay readable for staff and are marked as replaced. The client opens only the latest version the owner approved.
- While a revision waits for the owner, the client still sees the last approved version.
- The client can approve only the latest approved version.
- The client approves with a button in the quotation. The system stores who approved, when and which revision.
- The system checks the stock again when the client approves. If a stone is no longer available, the approval stops and Sales sends a revision with that item as a preorder. If a returned piece of furniture is no longer available, the approval stops too and Sales is told, but it cannot become a preorder.
- Until they approve, the client can cancel the inquiry themselves. A client with no account cannot sign in, so Sales cancels for them, with a reason, at any time before payment. A quotation waiting for the owner is withdrawn first.
- For a client with no account, the Records Coordinator records the approval and attaches the signed quotation.
- After client approval, the quotation and the inquiry are locked.

### Quotation letter

The new system creates its own quotation letter as a PDF. Regray’s quotation template is the sample for its layout and wording.

| Part           | What it shows                                                                                                                                |
| -------------- | -------------------------------------------------------------------------------------------------------------------------------------------- |
| Cover          | Client, subject, date, location, the sales person and draftsman, and an opening message                                                      |
| Scope          | Each project with its photo, stones, price table and subtotal                                                                                |
| Cost summary   | Subtotals, discount, delivery and installation fees, 12% VAT, the total and the loyalty points used                                          |
| Payment scheme | Each step of the payment schedule entered for this quotation, with its name and amount                                                       |
| Other terms    | Delivery time, delivery and unloading rules, extra charges, projects outside Metro Manila, how long the quotation is valid, and bank details |
| Signatures     | The owner, and the client under Conforme                                                                                                     |

- The sample prints fixed payment percentages. The new letter does not, because the payment scheme comes from each quotation.
- The other terms start from the sample’s wording. The Administrator adds, edits, orders and removes them on the Quotation terms page, so a new rate or bank account needs no code change.
- A change to the settings applies to new quotations only. Quotations already sent keep their terms.

### Changes after approval or payment

Once the client approves the quotation, they cannot edit the inquiry, even before paying. They cannot change its details or add or remove projects. Extra work needs a new inquiry.

Only Sales can open a revision after that, and only when something must be corrected, such as a measurement or a stone that is no longer available:

1. Sales gives the reason for the revision. Work on the affected items waits.
2. The owner approves the revision, then the client.
3. The system compares the new total with what the client has already paid, and the difference is handled as shown below.
4. The system updates the reserved stock, and the quantity and arrival date of a preorder that has not arrived. Stone that already arrived for the order stays held for it. The Operations Coordinator updates the job order if it already exists, and Supply Operations is told once it is updated, if the order reached them. If the job order is still a draft and the revision changed what to prepare, the system takes its file off, so an old file cannot be submitted, and tells the Operations Coordinator what changed.

A paid inquiry keeps its current status while the revision is being approved. The earlier approved version stays in force until then.

### Payment when a revision changes the total

The examples use a first total of ₱100,000 and a quotation that asks for half as the initial payment.

| Case                               | Example                              | What happens                                                                                                                   |
| ---------------------------------- | ------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------ |
| Higher total, initial payment made | Paid ₱50,000. New total is ₱110,000  | The initial payment becomes ₱55,000. The client pays the missing ₱5,000 before the inquiry can proceed. The balance is ₱55,000 |
| Higher total, already paid in full | Paid ₱100,000. New total is ₱110,000 | The payment status goes back to Partially paid. The ₱10,000 is collected as the balance after completion                       |
| Lower total, balance remains       | Paid ₱50,000. New total is ₱90,000   | The balance becomes ₱40,000. Nothing is returned                                                                               |
| Lower total than the amount paid   | Paid ₱100,000. New total is ₱90,000  | The client gets ₱10,000 back                                                                                                   |

- The revision carries its own payment schedule. Steps already paid stay as they were, and the steps not yet billed take the revision's amounts.
- A billing statement that is sent but not paid when the client approves a revision is cancelled. Accounting sends a new one with the revision's amount for that step.
- The revision shows the new initial payment, and any amount the client must add or will get back.
- When more initial payment is due, Accounting sends a billing statement for it. The inquiry keeps its status but cannot move to the next step until the payment is recorded. Until then, the materials list cannot be submitted and nothing is released, but damage and preorders that arrive can still be recorded.
- When money is returned, the owner approves the revision and the refund together. After the client approves the revision, Accounting returns the money and attaches the proof.
- Returning the difference does not move the inquiry to For refund, so the work continues.

## Stage 4: Initial payment and order verification

Accounting confirms the initial payment, then the Records Coordinator checks the whole order. Operations cannot start until both are done.

### Billing and payments

Accounting bills the client one step of the payment schedule at a time. Each bill and each payment updates the payment status, the same way Sales updates the inquiry status: in a window, with what the step needs.

1. The inquiry appears in Accounting's list when the client approves the quotation. Nothing is billed yet, and the payment status is empty.
2. Accounting sends the billing statement for the first step, the initial payment. The system makes the billing statement as a PDF with the step's amount and the full amount left, and Accounting can replace it with their own file. Sending it moves the payment status to **Awaiting payment** and the inquiry to **Awaiting payment**, posts a card in the group chat and notifies the client. The Accounting user who sends it joins the group chat.
3. The client pays either the billed amount or everything that is left, online or in person. Any other amount is refused.
4. For a payment made in person, Accounting updates the payment status in a window:
    - **Partially paid** when the client paid the billed amount and some of the total is left.
    - **Fully paid** when the client paid everything that is left.

    Each update records the amount paid, the method, the reference number and the date received, and needs the invoice. The amount is kept, so the system always knows what was paid and what is left.

5. A payment made online through PayMongo is recorded and the status updated automatically. PayMongo's receipt is kept as the payment's invoice.
6. When the initial payment is recorded, the system reserves the inquiry's stock, so two clients cannot be promised the same slab, and the order goes to the Records Coordinator for checking. The Records Coordinator who approves the order joins the group chat.
7. For each next step, Accounting sends its billing statement when the step is due, such as on delivery. The payment status goes back to **Awaiting payment** until that step is paid, then to Partially paid, or Fully paid after the last step. The inquiry keeps its own status while later steps are billed.
8. Only one billing statement is open at a time, and the steps are billed in order.

| Channel                  | Methods                    | How it is recorded                                                                                           |
| ------------------------ | -------------------------- | ------------------------------------------------------------------------------------------------------------ |
| Online, through PayMongo | Card, GCash, Maya, QR Ph   | PayMongo notifies the system, which records the payment and its receipt and updates the payment status       |
| In person                | Cash, bank transfer, check | Accounting enters the amount, method, reference number and date, attaches the invoice and updates the status |

The browser returning from PayMongo never counts as payment. Only the signed PayMongo notification does.

- A check counts when Accounting records it. If it bounces, Accounting corrects the payment to zero with a reason, and the step is open again. If this puts the inquiry back to Awaiting payment, its reserved stock is freed and its waiting preorders are removed, until the initial payment is in again.
- A wrong entry is corrected with a new entry and a reason. The wrong one stays in the history. A payment confirmed by PayMongo cannot be corrected.
- A failed or expired online payment leaves the billing statement open, so the client can try again.
- If the client does not pay a billing statement, the system reminds them a day after it is sent and then once a week until it is paid, and Accounting can remind them sooner. A reminder goes in the app and by email, and is posted in the group chat as a card with the billing statement. A client with no account is reminded by email at the email on their client record.
- If the client approves but does not pay the initial payment, Sales cancels the inquiry when the quotation expires.
- If another project takes a stone after approval but before payment, Sales sends a revision with that item as a preorder and its new date. The owner and the client approve it before the client pays.
- QR Ph is offered only up to ₱50,000 per payment. Larger amounts use the other methods.
- Only the initial payment holds back the work. Later steps do not stop it; an unpaid step is reminded until it is paid.

### Order verification

The Records Coordinator works through this checklist:

- [ ] Approved quotation matches the items, quantities and total on the inquiry
- [ ] Client approval is on record for that revision
- [ ] Payments match the initial payment in the approved quotation and have receipts
- [ ] Client name, contact and site address are complete
- [ ] The needed files are attached
- [ ] Preorder items are marked, with the arrival date promised to the client

The Records Coordinator only checks and does not fix data. What Sales and Accounting entered is taken as correct at this step. They can add a note to the inquiry for the Operations Coordinator and the roles after them. The note is not for Sales, Accounting or the client. They cannot return the order or change its details, files, quotation or payments.

They also record approvals a client gives outside the app, such as by phone or on paper, and attach the proof.

- **Approve:** the inquiry moves to **For job order** and the Operations Coordinator is notified.

## Stage 5: Job order to completion

Four roles carry the verified order to completion, in this order: job order, installers, materials, schedule. Delivery-only and pickup orders skip the installers.

The installer comes before materials because they know what the work needs. Supply Operations releases what is on their list.

### Job order (Operations Coordinator)

1. Opens the verified order, reads the Records Coordinator’s note and creates the job order with its own number.
2. Uploads the job order file. It lists the materials, sizes, finishes, cutting details and site notes for each project.
3. Submits it. The inquiry moves to **Assigning installers** and the Installation Coordinator is notified.

The job order is internal. The client does not see it.

### Installer assignment (Installation Coordinator)

1. Reviews the job order and the site, and checks each installer’s schedule to see who is free around the inquiry’s target date. The Project Coordinator sets the exact dates later, after the materials are released.
2. Picks one installer for the inquiry. That installer does every project on its approved quotation, and there is no lead installer. An inquiry never has two installers at the same time, but an installer can have several inquiries. The Installation Coordinator who assigns the installer joins the group chat.
3. Enters the materials list the installer gives, because installers have no login. The installer checks the stone and furniture on the job order, and adds the supplies each project needs, such as adhesive, grout, cement and tools. The Installation Coordinator ticks each project the installer checked. A new installer, or a change to the job order, clears the ticks, and the installer checks again. This also applies after the list is submitted, and the inquiry keeps its status. The order goes back to the Installation Coordinator’s waiting list, and Supply Operations cannot release its materials until every project is ticked again. The list can be added later: the installer stays assigned, and the inquiry stays at **Assigning installers** until the list is submitted.
4. Submits the list. The inquiry moves to **Preparing materials** and Supply Operations is notified. A list with no materials on it cannot be submitted, so the order does not reach Supply Operations before the materials are added.

Until Supply Operations releases any of the materials, the Installation Coordinator can change the installer and add, change or remove materials, with no reason needed. A submitted list always keeps at least one material. After that, even if only part of them went out, replacing the installer and adding, changing or removing a material each need a reason. Supply Operations then releases what was added, and takes back what was removed. A new installer takes over the dates already set. The Project Coordinator is told who replaces whom. If the new installer is booked on those days for another order, both coordinators are told which one, and the Project Coordinator moves the dates. It is a warning, so the change still goes through.

While a refund waits for a decision, the installer and the materials cannot change. If the refund is declined, the work goes on with the same installer.

The materials list is internal. Supplies on it do not change the quotation or the total. If the installer finds that the stone or furniture itself is wrong, Sales opens a revision.

Delivery-only and pickup orders need no installer, so they go from For job order straight to Preparing materials. Supply Operations then works from the job order alone.

### Material release (Supply Operations)

1. Reviews the job order and the materials list from the installer.
2. Picks the stock for each stone, returned piece of furniture and supply. Preorder stones are ordered outside the system. Supply Operations records them here when they arrive, and updates the arrival date if it differs from the one in the quotation. A stone that arrives is added to the inventory, held for its order. The inquiry shows **Sourcing** until every preorder item arrives. If a supply is short, Supply Operations buys it and adds it to the inventory first.
3. Releases the reserved stone and furniture, and the supplies, to the project. The system deducts the stock and records who released what and when.
4. When every stone, returned piece of furniture and supply is released, the inquiry moves to **Not started** and the Project Coordinator is notified.

A partial release is allowed. The inquiry stays at this step until nothing is outstanding.

If the installer needs more supplies after that, or different ones, the Installation Coordinator changes the materials list with a reason. Supply Operations releases what was added and returns what was removed to the inventory. Released stone that a revision no longer needs is taken back the same way. A tool or an unused supply that comes back after everything was released is not asked for again. The inquiry’s status does not change.

Released does not mean the stone has left the warehouse. It means the stock now belongs to the project and can be cut, built into furniture or delivered as it is, depending on what the project needs.

If a stone breaks during production or delivery, Supply Operations marks it damaged and releases a replacement, unless the order no longer needs one. If there is none, the item becomes a preorder and the Project Coordinator marks the inquiry **Delayed**. Damage can be recorded while a revision is still being decided. A returned piece of furniture that is damaged cannot be ordered again, so it never becomes a preorder.

### Schedule and progress (Project Coordinator)

The Project Coordinator works from one **Projects** page. It lists the orders they follow, and the one that is picked opens beside the list, with its projects, its timeline and the versions sent. Setting or changing the dates, asking for another installer, starting or finishing a project, updating the status and completing the inquiry each open in a window on that page. The **Inquiries** page is only for reading. It opens the job order, and the group chat for those who are in it.

1. Sets the delivery, then a target start date and duration for each project. The delivery takes from 1 to 2160 hours (90 days), so an international shipment fits too. Every hour counts, including nights, Sundays and holidays. A project cannot start before the day the delivery arrives. The system works out when each project and the whole inquiry will be completed.
2. Sets the dates and duration for the installer, which cover every project in the inquiry.
3. The system warns when an installer is already booked on those dates. The Project Coordinator then asks the Installation Coordinator to reassign. Days that wait for another client's approval count as booked too. An installer is no longer booked for an order once its projects installed on site are finished.
4. Sends one schedule for the whole inquiry to the client, who approves it or asks for another date in a window over their calendar. Asking needs the delivery date they prefer and a reason. The email and the notice open that window, and the calendar shows a notice above it while an answer waits. Until the client approves, the inquiry stays at Not started, or goes to Delayed and back when the dates will be missed.
5. If the client does not answer, the system keeps reminding them and the inquiry waits. Once a new date in the schedule has passed, it can no longer be approved: the reminders to the client stop, and the Project Coordinator sends new dates. The Records Coordinator can record an approval, or a wish for another date, given by phone, with proof.
6. Updates progress: **Production**, **For delivery**, **For installation**, **Ongoing**, **Delayed** or **On hold**. Delayed and On hold need a reason, and the inquiry can go back to the status it had, also Not started. While it is On hold, no project is started or finished and the inquiry cannot be completed.
7. Marks each project as finished and attaches photos. A start or a finish made by mistake can be undone with a reason until the inquiry is Completed. The photos stay on the project.

If a revision raises the initial payment, no project starts and the status does not move on until the rest is paid. The inquiry can still go to Delayed or On hold and back, and a project that already started can still be marked finished.

The Project Coordinator joins the group chat when they first send dates or update the progress.

A date change needs a reason and the client’s approval. The old date stays in the history. The installer's new days wait with the new dates, and count only once the client approves them. When only the installer's days change, they count at once, or join the schedule the client is still checking, and the Installation Coordinator is told. Dates can still change after part of the work is done. A delivery that is done and projects that are finished keep their dates, and only the rest can move.

A late order gets a new completion date, step by step:

1. When the Project Coordinator marks an inquiry **Delayed** and it has approved dates, the window to change the dates opens next. They can choose **Later** when the new date is not known yet, such as while a replacement stone is on its way.
2. Until new dates are sent, the order shows **Needs a new completion date** and stays with the orders that wait for the Project Coordinator. The system reminds them after a day.
3. The day after a target completion passes with the project unfinished, the order shows as **Overdue** and the Project Coordinator is told to mark it Delayed or to change the dates. The system never marks an inquiry Delayed by itself, because that tells the client. Nothing is overdue while the inquiry is On hold.
4. New dates still need a reason and the client's approval. Approving them does not end Delayed: the Project Coordinator moves the inquiry back to the status it had.

### Completion and balance (Project Coordinator, then Accounting)

1. When every project is finished, the Project Coordinator moves the inquiry to **Completed**. This is their decision, and the client does not need to sign off. It waits while the inquiry is On hold, a revision is being decided, the job order needs an update, a material is not released, or part of the initial payment is not paid. A quotation can no longer be answered once the inquiry is Completed.
2. The client, Sales, the owner and Accounting are notified.
3. If the schedule has a step left, such as After completion, Accounting sends its billing statement, less any loyalty points used. The client pays online or in person.
4. When the last step is recorded, the payment status moves to **Fully paid**, the client earns their points and the inquiry is locked.

A client who already paid in full skips this. They earn their points, and the inquiry is locked, as soon as it is Completed.

If the balance is not paid, the system reminds the client, Accounting and Sales. The owner sees overdue balances in the reports.

## Cancellation and refund

A client can cancel the inquiry themselves until they approve the quotation. Between approval and payment, Sales cancels it for them, with nothing to refund. After paying, the owner must approve the refund. These steps are for cancelling the whole inquiry. Money returned because a revision lowered the total is covered in Stage 3.

1. The client asks in the chat or in writing. Sales moves the inquiry to **For refund** with the reason, and all work on it stops.
2. Sales proposes the refund amount, based on how far the work has gone: materials bought or cut, and delivery or installation already done.
3. The owner approves or declines the amount. If declined, the inquiry returns to the status it had before.
4. Accounting pays the refund and attaches the proof. Online payments go back to the same card or e-wallet through PayMongo. Other payments are refunded by bank transfer, check or cash. A cash refund needs a receipt the client signs, attached as the proof.
5. Supply Operations decides which stock goes back to the inventory. Materials already cut or used cannot be returned. Everything is checked at once, and a slab comes back whole or not at all. A finished piece of furniture that comes back and can be sold again is added to the inventory as returned furniture.
6. The inquiry moves to **Cancelled**, its installer is freed and the points it earned are removed.

### To be added later: custom slab sizes

For now, orders are only for the slab sizes in the system. A custom size, or a stone cut to a client’s own size, is not supported in stock. This needs to be added later:

- How a custom size is matched to a slab, and what happens to the piece that is left over
- How many slabs a line needs when Sales prices it by area. Until then, the system uses the number of pieces on the inquiry, also when a revision changes the area. A line priced by piece uses its own quantity.
- How Sales changes the size of a stone after the client approves

### To be added later: refunds for preorders

The first version has no rule for a client who cancels a preorder after paying. This needs to be added later. These points must be decided first:

- How much the client gets back
- What happens when the supplier keeps part of the payment
- What happens to the stone if it still arrives

## Showroom booking

A showroom visit is booked by the client or by Marketing. The client’s lead must be claimed before a sales person is assigned, and the sales person then approves the visit. A booking is separate from the inquiry stages, so it can happen before or during an inquiry.

_Diagram: Only the Marketing user who claimed the lead assigns Sales (showroom booking · booked by the client or Marketing)_

### Booking status

| Status         | When                                                                                                 | Client sees |
| -------------- | ---------------------------------------------------------------------------------------------------- | ----------- |
| Pending        | The client booked, or Sales declined. Waiting for the lead to be claimed or the lead owner to assign | Pending     |
| Awaiting sales | The lead owner assigned a sales person                                                               | Pending     |
| Confirmed      | The sales person approved. The booking is ready                                                      | Confirmed   |
| Attended       | Sales marked that the client came                                                                    | Attended    |
| Cancelled      | The client or Marketing cancelled, or the client did not attend                                      | Cancelled   |
| Expired        | The visit time passed before Sales approved                                                          | Expired     |

### Rules

- When a client with no claimed lead books, every Marketing user sees the booking. The first to claim the lead becomes the lead owner and can then assign Sales.
- If the lead is already claimed, the booking goes straight to its lead owner. Only that Marketing user or the Administrator can assign Sales, from the Leads page or the Showroom visits page.
- Visits are open every day except holidays, from 10:00 AM to 6:00 PM, in 30-minute steps. Nobody can book a date on the Administrator’s holiday list. Clients book from the next day onward, and Marketing can book for the same day.
- If a holiday is added on a date that already has bookings, the system notifies the lead owner of each one, or all Marketing if the lead is unclaimed. They move the visit to another day with the client.
- Marketing can book for a client whose lead they own, with or without an account. Booking for a new client makes them the lead owner. The Administrator can book for any client with a claimed lead, and picks the sales person in the same window.
- Only the assigned sales person can approve or decline. Declining needs a reason and sends the booking back to the lead owner. Approving, declining, and marking that the client attended or did not come each ask to confirm in their own window first.
- A site visit works the same way. Marking it as visited, changing its date and cancelling it each open their own window, from the card above the calendar or from the visit itself. Changing the date and cancelling need a reason. Sales cannot book one on a holiday or move one to a holiday.
- The client and the lead owner can change or cancel a booking, with a reason. Sales approves again when the date or time moves, or when the client changes anything.
- Several clients can book the same time, because different sales people can take them. The system warns Marketing when the sales person already has a visit at about the same time.
- The client is reminded on the day and one hour before. Marketing and Sales are reminded of bookings still waiting for them.
- Deliveries and installations are not booked here. The Project Coordinator schedules them and the client approves.

## Approval gates

An inquiry cannot move forward until the approval for its current step is recorded. The system blocks the next step and shows who it is waiting for.

| Approval needed                                | Given by            | Blocked until then                               |
| ---------------------------------------------- | ------------------- | ------------------------------------------------ |
| Site visit date, if a visit is needed          | Client              | The site visit                                   |
| Quotation or revision                          | Owner               | Showing it to the client                         |
| Quotation                                      | Client              | Payment, order verification and every step after |
| Initial payment                                | Accounting          | Order verification                               |
| Added initial payment, if a revision raises it | Accounting          | The inquiry’s next step                          |
| Order verification                             | Records Coordinator | Job order                                        |
| Schedule                                       | Client              | Production, delivery and installation            |
| Finished work                                  | Project Coordinator | Completed status                                 |
| Refund                                         | Owner               | Paying the refund                                |

- The client can approve the schedule or ask for another date, with the delivery date they prefer and a reason. The Project Coordinator then plans around that date and sends a new schedule.
- Changing the dates or duration of an approved schedule needs the client’s approval again. The approved schedule stays in force until then.
- A schedule can be approved only until its first new date, on that day at the latest. A date that the approved schedule already had does not count. The Records Coordinator can still record an approval the client gave in time.
- When a client approves outside the app, by phone or on paper, only the Records Coordinator or the Administrator can record it, with proof.
- The Administrator can give any approval in this table. Apart from the Administrator, only the backup that the Administrator named for the owner can approve for the owner.
- Every gate still needs a recorded approval, and the steps stay in order. An approval given by the Administrator is recorded under their own name and role, so it never looks like the owner, the client or another role gave it.

## Statuses

Each inquiry has one inquiry status and one payment status. The lead has its own status, which the client never sees.

### Lead status

| Status    | Set by    | When                                                            |
| --------- | --------- | --------------------------------------------------------------- |
| Unclaimed | System    | The client chats, sends an inquiry or books a showroom visit    |
| Claimed   | System    | A Marketing user claims it                                      |
| Qualified | Marketing | The lead is worth a quotation. Sales and draftsman are assigned |
| Lost      | Marketing | The lead will not proceed. A reason is required                 |

### Inquiry status

An inquiry shows one status at a time, from first inquiry to completion. The system sets a status when a role finishes its step, and Sales and the Project Coordinator set the rest. Statuses that do not apply are skipped, such as For installation on a delivery-only order.

The status covers every project in the inquiry. It moves forward when the last project reaches that step, so the inquiry is Completed only when all of its projects are done.

| Status               | Set by                       | When                                                                                                              | Client sees              |
| -------------------- | ---------------------------- | ----------------------------------------------------------------------------------------------------------------- | ------------------------ |
| Pending              | System                       | The inquiry is created and the lead is not yet qualified                                                          | Pending                  |
| Negotiation          | System                       | The lead is qualified and staff are assigned                                                                      | Negotiation              |
| Site visited         | Sales                        | The team has visited the site during the negotiation                                                              | Site visited             |
| For approval         | System                       | Sales submits a quotation or revision                                                                             | Negotiation              |
| Quoted               | System                       | The owner approves the quotation                                                                                  | Quoted                   |
| For revision         | Sales or Client              | The client asks for changes                                                                                       | For revision             |
| Awaiting payment     | Accounting                   | Accounting sends the billing statement for the initial payment                                                    | Awaiting initial payment |
| Partially paid       | Accounting or System         | The initial payment is recorded and some of the total is left. The Records Coordinator checks the order           | Partially paid           |
| Fully paid           | Accounting or System         | Everything is paid. The Records Coordinator checks the order                                                      | Fully paid               |
| For job order        | System                       | The Records Coordinator approves the order                                                                        | Order confirmed          |
| Assigning installers | System                       | The job order is uploaded and the order needs installation                                                        | Order confirmed          |
| Preparing materials  | System                       | An installer is assigned and their materials list is submitted, or no installer is needed                         | Preparing materials      |
| Sourcing             | System                       | The order has a preorder stone that has not arrived yet                                                           | Sourcing                 |
| Not started          | System                       | All materials are released. Waiting for the client to approve the schedule                                        | Not started              |
| Production           | Project Coordinator          | The client has approved the schedule, and the stone is being cut, finished or built into furniture                | Production               |
| For delivery         | Project Coordinator          | The order is ready and waiting for its delivery or pickup date                                                    | For delivery             |
| For installation     | Project Coordinator          | The order is on site and waiting for the installer                                                                | For installation         |
| Ongoing              | Project Coordinator          | The installer is working on site                                                                                  | Ongoing                  |
| Delayed              | Project Coordinator          | A target date will be missed. A reason is required                                                                | Delayed                  |
| Completed            | Project Coordinator          | Every project in the inquiry is finished                                                                          | Completed                |
| On hold              | Sales or Project Coordinator | Work pauses. A reason is required                                                                                 | On hold                  |
| For refund           | Sales                        | The client asks for a refund after paying                                                                         | For refund               |
| Cancelled            | Client, Sales or System      | The client cancels or declines, the lead is lost, Sales cancels an unpaid inquiry, or the approved refund is paid | Cancelled                |

Sales updates the status up to the client's approval, and sets For refund. The Project Coordinator updates it from **Production** to Completed. Later steps of the payment schedule change only the payment status, so the inquiry keeps its own status, such as Production or Completed. After On hold or Delayed, the inquiry goes back to the status it had before.

### Payment status

| Status         | Meaning                                                 |
| -------------- | ------------------------------------------------------- |
| Awaiting       | A billing statement was sent and is not paid            |
| Partially paid | The billed steps are paid and some of the total is left |
| Fully paid     | The whole total is paid                                 |
| Refunded       | The approved refund was paid back to the client         |

On the Sales pages, and on the page where the Owner opens an inquiry, the payment status has its own badge beside the inquiry status. While the inquiry is at Awaiting payment, Partially paid or Fully paid, the inquiry badge reads Quoted.

### Due status

An open inquiry with a target date also shows how close that date is. Completed and Cancelled inquiries show none.

| Status   | When                                      |
| -------- | ----------------------------------------- |
| On track | The target date is more than 7 days away  |
| Due soon | The target date is today or within 7 days |
| Overdue  | The target date has passed                |

## Feature requirements

These are the modules behind the process. Intake, quotation and payment rules are in their stages above.

### Public website

Anyone can browse the website without signing in. It carries over Regray’s current pages.

| Page                          | What it shows                                                              |
| ----------------------------- | -------------------------------------------------------------------------- |
| Home                          | Regray, its brands and its latest finished projects                        |
| Our brands                    | Every brand, each with its own page, company profile, stones and furniture |
| Stone and furniture pages     | Photos, sizes, finishes and details of each product                        |
| Showroom                      | Location and visiting hours                                                |
| About, News, Rewards, Contact | Company story, finished projects, the points program and contact details   |
| Terms, Privacy, Refund policy | The legal pages, updated to the new payment and refund rules               |

- A visitor signs in or registers to chat, send an inquiry, preorder, book a visit or save a product.
- Signed-in clients can save products into folders and keep their addresses for the next inquiry.
- Stone pages show whether the stone is in stock or **Available to order**, which staff call a preorder. Returned furniture is never offered as a preorder. Furniture made by Regray shows no stock label. Prices are not shown, because they come with the quotation.
- The Administrator manages the brands, products, services and finished projects that appear on the website.

### Catalog administration

The Administrator keeps the catalog on the same pages as in Regray. Changes from Regray are listed at the end of this section, and come from the new operations and inventory flow.

| Menu           | Page            | What it manages                                                                                    | Layout     |
| -------------- | --------------- | -------------------------------------------------------------------------------------------------- | ---------- |
| Brands         | Brands          | The brands shown across the website                                                                | Card grid  |
| Inventory      | Inventory       | Stones, furniture and materials, in stock                                                          | Data table |
| Specifications | Stone types     | The types of stone, with the finishes, edge profiles, applications and care tips their stones show | Data table |
|                | Sizes           | The slab sizes a stone can come in                                                                 | Data table |
|                | Thicknesses     | The thicknesses a stone can be cut in                                                              | Data table |
|                | Finishes        | The finishes a stone type comes in and an inquiry asks for                                         | Data table |
|                | Edge profiles   | The edges a stone type is cut with and an inquiry asks for                                         | Data table |
|                | Furniture types | The types of furniture a piece is filed under                                                      | Data table |
|                | Applications    | Where a stone type suits, as its stones’ pages list it                                             | Data table |
|                | Care tips       | How to care for a stone, as its stone type’s pages list it                                         | Data table |
| Services       | All services    | What clients can ask for on the inquiry form                                                       | Data table |
|                | Service types   | The first choice of “What do you need?”                                                            | Data table |
|                | Questions       | What a service can ask about a project or a stone row                                              | Data table |
|                | Choices         | The choices questions pick from, with their pictures, descriptions and services                    | Data table |
| Projects       | Projects        | The website’s finished projects, called Showcases in Regray, and their categories                  | Card grid  |

**How every catalog page works:**

- A search box on the left, filters on the right, then the rows. A data table shows 10 rows per page, with “Showing 11–20 of 42” and a pager.
- Each page has its own place in the menu, without tabs. **Add**, **View** and **Edit** open a window.
- A row shows whether it is on as a badge. Its three dots hold **Edit**, the action that switches it on or off, and **Archive**. An item that is off stays on the products, inquiries and quotations that use it, but cannot be picked again. A finish, edge profile, application or care tip that is off also leaves the stone pages. Hiding a brand takes its products off the website and the inquiry form with it. Editing never switches an item. Choices have no switch.
- **Archive** asks first. An item can be archived only while nothing uses it. Otherwise the window says what uses it and offers to hide it instead. Archived items leave the website, and the page shows them only under its **Archived** status, with who archived them and when. **Restore** asks first, and the item comes back switched off, except a choice, which is offered again at once. It is refused while what it belongs to is archived, or when another item has taken its name. A restored holiday closes its day again at once.
- A field whose values have a page of their own, such as a size, thickness, finish or brand, is a dropdown or tick boxes, never typed. One that is switched off is offered only where it is used already.
- Names are unique, ignoring case. Stones and furniture each have their own names, and a returned piece can have the name of any other furniture. A slug is made from the name when the item is added and does not change afterwards, because links use it.
- Each save runs in one database transaction with its audit log entry.
- Only users with `catalog.manage` can open these pages, and the server checks it on every action.

**Inventory**

| Part     | What it holds                                                                                                                                                                                                                                                                                                                       |
| -------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Columns  | Product (thumbnail, name, and its brand or the order it came back from), Type, Details (stone or furniture type), In stock, Price, State, Actions                                                                                                                                                                                   |
| Filters  | Search by name, type (stones, furniture, materials), brand, status (on website, hidden, low stock, archived)                                                                                                                                                                                                                        |
| Add item | Supply Operations’ own choice and windows: a stone, returned furniture or materials. For a new stone and for returned furniture they also have the price and its unit                                                                                                                                                               |
| Edit     | A stone: name, stone type, brand, origin, description, 1 to 13 photos, its sizes (a size with a thickness, or no set size, with a price and unit), size note. Returned furniture: Supply Operations’ window with the price. Furniture made by Regray: name, type, brand, table shape, table base design, price, description, photos |

- The Administrator adds only stock: stones, returned furniture and materials. Supply Operations’ page never gets a price, and the server refuses one from it.
- The price of a new stone goes on the size row its size and thickness come from.
- Each product is one row, with all its pieces in stock. The Administrator adds and corrects stock and materials here too, with the same actions as Supply Operations: those of a stone’s piece are beside it in the stone’s view, and those of returned furniture and materials in the row’s three dots. Materials have no price. A returned piece that was archived from the inventory cannot be shown on the website again.
- Photos of stones, furniture and projects are picked in one field, as in Supply Operations’ forms. A star marks the cover photo, which shows first on the website. A cover that is no longer the cover stays as an ordinary photo, and removing the cover makes the next photo the cover. New photos can be JPG, PNG or WebP, up to 10 MB each, 60 MB together and 20 at a time.
- A stone’s size rows decide what the inquiry form lists on its stone row.
- A piece of furniture’s table shape and base design are picked from the choices its service offers, without a custom or “advise me” one. An archived one is listed only for furniture that has it.

**All services**

| Part    | What it holds                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| ------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Columns | Service, Service type, Price, Asks, Status (visible or hidden), Actions                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| Filters | Search by name or description, service type, status (all, visible, hidden, archived)                                                                                                                                                                                                                                                                                                                                                                                                                          |
| Drawer  | Name, service type, description (up to 500 characters), price and unit, picture, what it includes (up to 8 lines), needs stones and the stone types it is made from, how it reaches the client (delivery or pickup, or installed), the delivery line and the date line (up to 500 characters each), lead time in days (0 to 365), asks residential or commercial, offers backlit, is an application or asks which application, the questions it asks in order with required on or off, visible, display order |

- A service that needs stones must have at least one stone type. A service that needs no stones cannot ask a stone-row question.
- An application cannot ask which application.
- A service is offered on the form only when it and its service type are visible and, if it needs stones, it has a stone type.

**The lists**

| List            | Columns                                | Drawer                                                                                                                                                                            |
| --------------- | -------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Stone types     | Stone type, Stones, Order, Status      | Name, description, picture, can be backlit, finishes, edge profiles, applications, care tips                                                                                      |
| Sizes           | Size, Stones that use it, Status       | Width, length, unit                                                                                                                                                               |
| Thicknesses     | Thickness, Stones that use it, Status  | Thickness, unit                                                                                                                                                                   |
| Finishes        | Finish, Type, Stone types, Order       | Name, description, picture, an “advise me” choice                                                                                                                                 |
| Edge profiles   | Edge profile, Type, Stone types, Order | Name, description, picture, an “advise me” choice                                                                                                                                 |
| Furniture types | Furniture type, Pieces, Order, Status  | Name                                                                                                                                                                              |
| Applications    | Application, Stone types, Status       | Name                                                                                                                                                                              |
| Care tips       | Care tip, Stone types, Status          | Tip                                                                                                                                                                               |
| Service types   | Service type, Services, Order, Visible | Name, picture. Hiding a service type hides its services                                                                                                                           |
| Questions       | Question, Answer, Asked, Services      | Question, answered on a stone row or for the project, answer type (choice, number, text, yes or no), its choices, suggested answers, what the own answer reads, the line under it |
| Choices         | Choice, Type, Used by                  | Name, description, picture, type (ordinary, custom, advise me, same as stone), how a size is asked (diameter, or width × length), the services it is offered for                  |

- A question picks its choices from the Choices list, so one choice, such as “Not sure yet, advise me”, is written once and used by several questions.
- A question can have one custom choice and one “advise me” choice at most.
- An archived question is taken off the services that ask it. One asked on a stone row, and the table shape and size questions, cannot be archived.
- An inquiry keeps what it already has when it is edited, even once it is hidden or archived: its service, application, stones, finishes, edge profiles and choices, and its answers to questions no longer asked. Changing the project’s service drops the answers of the old one. The form offers nothing else that is hidden or archived, and a stone of a hidden or archived brand cannot be newly picked.
- A choice cannot be archived while a question that uses it would be left with fewer than two.

**Brands** shows a card per brand, with search by name and status. Its window has the name, tagline, website, display order, logo, cover, description, facts (one on each line, such as “Founded: 1967”), what it makes and social links.

**Projects** shows a card per project, with search by name and status. Its window has the name, location, year completed, photos (1 to 31, one of them the cover photo), overview, the products used and categories.

**Changes from Regray:**

- **Prices** are new, and are a field of the product and service forms, with no page of their own. A stone has a price for each size row, and a piece of furniture or a service has one. A price has a unit, can be left empty, and starts the day it is saved. A changed price adds a row, one corrected the same day changes that day’s row, and an emptied one takes the item’s prices off. Quotations keep the price they were made with. A price alone does not keep an item from being archived. The AI quotation draft will read them.
- **Returned furniture** is added as stock, by Supply Operations or the Administrator. It needs no stones.
- The website’s stock label comes from the inventory, not from these pages.
- **Supplies**, shown as materials, are on the Inventory page only, and never on the website.
- A new stone can also be added by Supply Operations on the Inventory page. It is on the website and the inquiry form right away. More pieces can be added to a hidden stone, which is marked Hidden in the list and stays hidden. An archived stone is restored by the Administrator first.
- Regray’s brands, products, services and showcases permissions become the one `catalog.manage` permission.

### Saved items and folders

Clients save the stones and furniture they like and sort them into folders, the way Pinterest uses boards.

1. The client taps the heart on a product. It is saved right away.
2. A **Save to** list opens with their folders. They pick one or more, or create a new folder.
3. The Saved page shows every saved product, and every folder with its name, count and a cover made from its latest photos.
4. Inside a folder, the client can take a product out, rename the folder or delete it.
5. **Request a quote** on a folder opens a new inquiry already filled in. Each piece of furniture becomes its own project, with the stones that fit it. Returned furniture needs no stones. If the folder has more than five pieces of furniture, the client picks which five to include.

- A product can be in several folders. Tapping the heart again removes it from all of them.
- Deleting a folder keeps its products saved.
- When a saved stone that was out of stock is available again, the client gets a notification. It also goes to their email if their email switch is on.
- Stock that arrives for another client’s preorder does not count as available, so it sends no notification.
- A client can have up to 50 folders, each with a different name. Only they can see them.

### Saved addresses

Clients keep an address book, the way TikTok Shop does, so they do not type the site address again for each inquiry.

1. The client adds an address by searching the map, dragging the pin or using their current location. The map is Mapbox, limited to the Philippines.
2. The system fills in the region, province, city, barangay and postal code from the pin. The client corrects any part that does not match.
3. They add the house or unit number, street, landmark, and the contact person and phone number at the site.
4. They give it a label, such as Home, Office or Site.
5. On a new inquiry, the default address is already selected. The client can pick another saved address or add a new one there.

- A client can save up to five addresses. The first one is the default, and they can change the default at any time.
- If the default is deleted, the address changed most recently becomes the default.
- An inquiry keeps its own copy of the address, so editing or deleting a saved address never changes an inquiry already sent.
- Marketing enters the address with the same map when recording an inquiry for a client.
- If the map cannot load, the client picks the region, city and barangay from lists.
- The pin is shown to the Project Coordinator on the delivery and installation schedule.

### Authentication

- Every user signs in, clients and staff alike. The chat opens only after sign-in.
- Clients register with their name, a Philippine phone number, and an email and password or Google, and verify their email. They must agree to the Terms & Conditions first.
- Clients can change their name, email and phone number in Account & Security. Staff see the new name and phone number on the client’s record.
- A client who registered with Google has no password. They can email themselves a link to set one, which signs them out.
- Google sign-in uses Google OAuth through Laravel Socialite.
- Staff accounts are created by the Administrator with a random password, which the system shows to the Administrator once. The Administrator can also reset someone else’s password to a new random one. Its user must choose their own password at the next sign-in.
- Password reset and two-factor authentication are available to all. Two-factor is required for the Owner, Accounting and Administrator. Until it is on, they open no page of the business.
- The Administrator can turn off someone else’s two-factor when they lost their phone and recovery codes. It signs them out everywhere and is logged. A role that needs two-factor sets it up again first.
- The Administrator gives a reason to deactivate an account, and it loses access immediately while its history stays. Someone with open inquiries, leads (decided ones too, as the lead owner still answers the client’s chat) or showroom visits to come cannot be deactivated, or given another role, until a colleague has them. Its user cannot take it back, and it is never deleted.
- A new role takes the person out of the chats with clients. Their direct chats with colleagues stay. Someone who becomes an Administrator stays in all of them.

### Deactivating an account

A client can close their own account in Account & Security. It is deactivated first, and deleted 30 days later.

1. The client enters their password to confirm, and is signed out on every device. Nothing is deleted yet.
2. For 30 days they can sign in and reactivate it. Until they do, they see only the date it will be deleted.
3. After 30 days, the system erases their name, email, phone number, password, two-factor setup, Google connection, notifications and refused sign-ins. The same email can then register again.

- What stays is their agreement to the Terms, their changes to the email switch and the audit log, with their dates and IP addresses. These records are never deleted, so the account’s row stays under the name **Deleted account**.
- A client with a lead, inquiry, booking or chat cannot deactivate their account. They are told why and can contact Regray.
- If Marketing opens a lead for a client during the 30 days, the account is not deleted. It stays deactivated.
- Opening loyalty points are deleted with the client.
- Staff cannot deactivate their own account. The Administrator manages it.

### Terms and policies

Three legal pages are open to everyone on the website. Regray already has all three, so the new system starts from them and changes what no longer matches.

| Page                   | What it covers                                                                                                                                                    | What must change from Regray                                                                                                                                                                   |
| ---------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Terms & Conditions     | Accounts, inquiries, quotations, prices and VAT, payment, delivery and installation, natural stone variation, cancellation, visits, loyalty points, governing law | Replace the fixed 100%, or 70% and 30%, with the payment terms stated in the client’s quotation. Add preorders, the client’s approval of the schedule, and the automatic use of loyalty points |
| Privacy Policy         | What personal data is collected, why, who receives it, how long it is kept, and the client’s rights under the Data Privacy Act of 2012                            | Add saved addresses, the contact person at the site, and Mapbox as a service that receives map searches and locations. Replace deleting an account with deactivating it, and say what is kept  |
| Return & Refund Policy | Cancelling before and after payment, items that cannot be returned, defects, and how refunds are paid                                                             | Add that the owner approves every refund, and that the client gets the difference back when a revision lowers the total below what they paid. The rule for cancelled preorders comes later     |

- A client must tick **I agree to the Terms & Conditions** to register, including with Google. The box starts empty, and the Terms open without losing what they typed.
- The system records which version they agreed to, the date and time, and the IP address. These records are never changed or deleted.
- When the Terms change, the page gets a new version date and each client agrees to the new version the next time they sign in.
- Clients can read the Terms again, and see when they agreed, in Account & Security.
- For a client without an account, the signed quotation carries the terms.
- A lawyer and Regray’s Data Protection Officer review the final wording before launch.

### Privacy Policy

Regray Stone & Furnitures Corp is responsible for the personal data, under the Data Privacy Act of 2012. The full wording is in `database/seeders/data/legal/privacy.md`. These are the promises in it that the system must keep:

| Part                    | What the policy says                                                                                                                                                                                             |
| ----------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Account details         | Name, email, phone number, password (stored scrambled) and an optional profile photo. From Google: name, email and Google account ID                                                                             |
| Project details         | Addresses, site details, measurements, photos, files, chat messages and visits                                                                                                                                   |
| Payment details         | Amounts, how they paid, and the card brand with its last four digits or the e-wallet used. Never the full card number or security code                                                                           |
| Technical details       | IP address and browser, and only the cookies the website needs. No advertising or tracking cookies                                                                                                               |
| Who receives it         | PayMongo, the hosting, email and error-alert services, the AI service staff use, the brands, suppliers and installers working on the project, and government agencies when the law requires it. It is never sold |
| Outside the Philippines | Some services keep data abroad, and are bound by contract to protect it                                                                                                                                          |
| How long it is kept     | Account details while the account is open, then as in Deactivating an account. Project and payment records for as long as tax, accounting and other laws require, then deleted or anonymized                     |
| Protection              | Encrypted connection, access only for staff who need it, and daily backups. A serious breach is reported to the client and the National Privacy Commission within 72 hours                                       |
| The client’s rights     | To see, correct, block, delete or receive a copy of their data, to object or withdraw consent, to claim damages, and to complain to the National Privacy Commission                                              |
| Promotional emails      | Only for clients who ask for them, and they can turn them off in Account & Security                                                                                                                              |
| Children                | Accounts are for adults. Regray does not knowingly collect data from anyone under 18                                                                                                                             |
| Contact                 | The Data Protection Officer, at info@regraystone.com                                                                                                                                                             |

- Erased details stay in the daily backups until those expire, which is up to 30 more days.
- A published version is never changed. New wording is saved as a draft, then published as a new version with its own date. Publishing asks to confirm that a lawyer and the Data Protection Officer reviewed it.

### Messaging

- Three conversation types: the Regray team chat (one per client), the inquiry group chat and direct staff chat.
- Messages arrive in real time over WebSockets, through Laravel Reverb, with unread counts, read receipts, typing status, replies and search.
- Images and files can be sent and previewed: PDF, PNG and JPG. A drawing is sent as one of these.
- An away message replies outside business hours.
- Deleted messages are hidden, and the audit log keeps the record.

### Inventory

- One table holds stones, returned furniture and installation supplies, and can show all of them or one type. There is one warehouse, so no location is kept.
- No two stones have the same pattern, so every stone is added one at a time, with its own label, number, photos and history. The label starts as the stone’s name and the next number, such as Calacatta II, and can be changed. Supply Operations can correct a stone’s details later.
- A stone is either already finished, with its finish, or not finished yet. One that is not finished yet can fill an order for any finish.
- The size and thickness of a stone are picked from the Administrator’s Sizes and Thicknesses, when it is added, corrected or arrives from a preorder. A stone that has another size already can keep it.
- Stones of the same type, size, thickness and finish show as one row with their count. Opening the row shows each stone.
- Furniture in the inventory is only pieces returned from an order that can be sold again. Each has its own photos, size and condition, and is reserved, released, returned and marked damaged like a stone. Regray never buys or reorders ready-made furniture. Furniture made by Regray is built from the released stone and is not stocked.
- Stones and returned furniture have 1 to 12 photos, one of them the main photo.
- A new type of stone, or a returned piece of furniture, added by Supply Operations is on the website right away, and the stone on the inquiry form too. The Administrator changes a stone’s name, type, brand and origin after that. Supply Operations can still correct each stone, and edit or archive returned furniture. Archiving a returned piece takes it off the website.
- An order is matched to stones of the same type, finish and thickness that are at least the size asked for, either way round. If no size was asked for, any size fits. The system picks a stone with the exact finish first, then the smallest that fits, then the oldest.
- Installation supplies, such as adhesive, grout, cement and tools, are tracked by quantity and have no photos. Supply Operations adds them. They never appear on the website or in a quotation.
- Stock states are available, reserved, released and damaged.
- Reserved means held for a paid inquiry. Released means handed to one of its projects for cutting, building, delivery or installation. Supplies are released without being reserved first.
- Every change is kept with its reason: received, reserved, released, returned, adjusted or damaged. It shows in the history of the stone, piece or supply, together with edits to its details. There is no separate page for these changes.
- A count covers everything in the warehouse: what is available and what is held for orders. If a held stone is missing or damaged, the system holds another one that fits the order. If there is none, Sales and Supply Operations are told.
- When an order is completed or cancelled, stone and furniture still held for it become available again.
- Tools and unused supplies go back to the inventory as returned.
- Stock can never go below zero, and the same stone or piece of furniture cannot be released to two projects.
- Each supply can have a low-stock level. When its stock drops to that level, Supply Operations is told. Stones and returned furniture have none.
- Preorders have no page of their own. The order in Material release shows the stone, the quantity and the expected arrival, and its arrival is recorded there. A preorder stone becomes stock only when it arrives.

Coming next, decided but not built yet:

- Clients will choose the exact piece, such as Calacatta II, on the brand page, the stone page and in the inquiry. On the brand page, each available piece will be its own card.
- Clients will see only available pieces. A stone that is reserved, sold or damaged will be hidden from the website and the inquiry, because each one is unique.
- A stone with no available pieces will still show as the general stone, marked **Available to order**. A client can ask for it without choosing a piece.

### Scheduling

- The calendar holds showroom and site visits, deliveries, project and installation days, target completions and the dates clients asked for. The Calendar section below says who sees which.
- Every schedule has a start, a duration and an end. Duration is in hours for visits and deliveries, and in working days for projects. A delivery takes up to 2160 hours, and every hour counts.
- Working days are normally Monday to Saturday, without Philippine holidays. The Project Coordinator can add a Sunday or holiday to a project when the team needs to work it.
- The Administrator keeps the holiday list. It is also used to close showroom bookings on those dates.
- Each project in an inquiry has its own start and duration. Projects at the same site can run one after another or at the same time. None of them starts before the day the delivery arrives.
- A project's duration runs from its target start to its target completion. Changing the duration moves the completion date.
- Each inquiry has one installer, with their own start and duration.
- The system records the actual start and finish, to compare planned and actual duration.
- The system warns about deliveries set before materials are released, and about installers whose inquiries overlap, including when a project is extended. Work an installer has finished no longer counts.
- Reminders go to the client and the assigned staff the day before each date: the delivery, the start of each project and of the installer, and the target completion. A client's reminder never names the installer. None go out while the inquiry is On hold.

### Calendar

Every role has a calendar that shows one month at a time, with no filters. On a phone, each day has a coloured mark for each schedule, and a tap on a day lists what it holds. The Administrator gets theirs once that role is built. Each one holds only what its role may see. The server leaves the rest out, so hiding it on the page is not enough.

**Who sees what**

| Role                                                                                                             | Whose schedules                                        | Showroom visits | Site visits | Deliveries and pickups | Project days | Target completion | Installation days | Client's target date |
| ---------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------ | --------------- | ----------- | ---------------------- | ------------ | ----------------- | ----------------- | -------------------- |
| Client                                                                                                           | Their own                                              | Yes             | Yes         | Yes                    | Yes          | Yes               | No                | Yes                  |
| Marketing                                                                                                        | The leads they claimed, with their inquiries           | Yes             | Yes         | Yes                    | Yes          | Yes               | Yes               | Yes                  |
| Sales                                                                                                            | The inquiries and the showroom visits assigned to them | Yes             | Yes         | Yes                    | Yes          | Yes               | Yes               | Yes                  |
| Draftsman                                                                                                        | The inquiries assigned to them                         | No              | Yes         | Yes                    | Yes          | Yes               | Yes               | Yes                  |
| Accounting                                                                                                       | Every inquiry whose quotation the client approved      | No              | No          | Yes                    | No           | Yes               | No                | No                   |
| Records Coordinator, Operations Coordinator, Installation Coordinator, Supply Operations and Project Coordinator | Every inquiry of a claimed lead                        | No              | Yes         | Yes                    | Yes          | Yes               | Yes               | Yes                  |
| Owner and Administrator                                                                                          | Everything, unclaimed leads too                        | Yes             | Yes         | Yes                    | Yes          | Yes               | Yes               | Yes                  |

- **Client:** the calendar is the first page after they sign in, in the same frame as the staff pages, and Calendar is the only item in its menu for now. Their notices are in the bell. On a phone, a list of everything that is coming follows the month. It shows the days of the work, but never the installer's name, staff notes, or why an inquiry is On hold or Delayed. Dates and site visits that wait for their answer show in a notice above the calendar, and open the window where they answer.
- **Marketing:** visits of unclaimed leads stay on the Showroom visits page, where they are claimed. When the Administrator moves a lead, its schedules move with it.
- **Sales:** they approve, move and mark their visits from the calendar, as before.
- **Accounting:** the calendar is only for reading. The window of a delivery or a target completion shows the next step of the payment schedule and the amount due, or that nothing is due.
- **Records Coordinator to Project Coordinator:** the five roles have the same calendar. They see the dates of inquiries that have not reached their step yet, so they can plan ahead. From the window of dates that wait for an answer, the Records Coordinator opens the page to record it, once it can be recorded. From dates that the client turned down or did not confirm in time, the Project Coordinator opens the form to set new ones.

**What it shows**

- Projects and installers are bars over their working days, so their length and overlaps are easy to see. A delivery that goes on to another day is a bar too, over every day until it arrives, Sundays and holidays included.
- New dates that wait for the client show beside the approved ones, which stay in force until the client approves. Days that the approved dates already cover are not drawn twice.
- Dates that the client turned down stay until the Project Coordinator sends new ones. Staff see them marked Another date asked, with the date the client prefers and their reason. The client sees that new dates are coming, or only the approved dates when there are some.
- On a computer, a busy day shows up to three bars, then its visits and deliveries, up to five lines in all. The rest is under a link such as **+4 more**, which opens a window with everything on that day.
- When an inquiry is Delayed, its old target completion stays and is marked Delayed. The new one shows beside it as waiting until the client approves.
- A target completion that passed with the project unfinished is marked Overdue, for staff only. The client sees the date without the mark.
- Finished projects and past deliveries stay and show as done. A finished project shows its actual dates.
- Cancelled visits and inquiries are left out. An inquiry at For refund shows no planned work.
- Every schedule opens a small window with the client, the reference, the project and the dates. **Open inquiry** shows there only for someone who can open that inquiry. Seeing a date on the calendar never gives access to the inquiry itself.
- All windows of the calendar look the same: what the schedule is and how it stands, its title, its details, a note, then the buttons with the main one last. On a phone they open from the bottom, with the main button first.

**Colours and legend**

The colour says what a schedule is, and its style says how it stands. The legend explains both, and lists only the types that the role can see.

| Schedule             | Colour |
| -------------------- | ------ |
| Showroom visit       | Violet |
| Site visit           | Teal   |
| Delivery or pickup   | Blue   |
| Project days         | Orange |
| Installation days    | Pink   |
| Target completion    | Green  |
| Client's target date | Slate  |

| How it stands                                                       | Style                                            |
| ------------------------------------------------------------------- | ------------------------------------------------ |
| Confirmed or approved                                               | Solid colour                                     |
| Waiting for an answer                                               | White, with a dashed outline in its colour       |
| Another date asked, not confirmed in time, to be marked, or overdue | Its colour, with a warning icon                  |
| Done                                                                | A pale shade of its colour, with a check         |
| Delayed                                                             | Its colour, with a red edge and the word Delayed |
| On hold                                                             | Its colour with stripes, and the words On hold   |

Each style has an icon, an outline or a word too, so nobody has to tell schedules apart by colour alone.

### Installer management

- Each installer has a name, contact number and active state. Two installers cannot have the same number.
- Once an order reaches the Installation Coordinator, every staff role that can open the inquiry reads its installer and materials list in the Materials tab. Only the Installation Coordinator changes them, and clients never see the tab.
- The Installation Coordinator sees each installer's current and upcoming inquiries, how long each one lasts and when the installer is next free.
- An inquiry has one installer at a time. Replacing them after any of the materials are released needs a reason, and those past assignments stay on the inquiry. The Project Coordinator is told, with any clash in the dates. Before that, a change needs no reason and is kept only in the audit log.

### AI

- **Quotation draft:** AI fills a draft from the inquiry's items, the prices on the products and services, and the standard terms. It flags anything missing instead of guessing.
- **Analytics:** authorized users ask questions about leads, sales, collections, stock and project delays. Answers link to the records they came from.
- AI only drafts and reads. It cannot submit, approve, send or change a status.
- AI sees only what the person asking is allowed to see.

### Loyalty points

The tiers and rates start the same as in Regray. The Administrator can change the tiers, the benefits, what a point is worth and the fewest points that can be used. A tier cannot earn back more than a higher one. Once a client has at least 1,000 points, they are used automatically on the next order, with no request and no approval.

| Tier     | Lifetime purchases from | Earns back |
| -------- | ----------------------- | ---------- |
| Silver   | ₱0                      | 1%         |
| Gold     | ₱1,000,000              | 1.5%       |
| Platinum | ₱5,000,000              | 2%         |
| Black    | ₱10,000,000             | 3%         |

- Silver earns one point for every ₱25. Each point is worth ₱0.25.
- Points are credited only when the inquiry is both Completed and fully paid, and removed if it is refunded.
- When Sales creates the client’s next quotation, the system applies all their available points if they have at least 1,000. With fewer than 1,000, the points stay and keep adding up. The quotation shows the points used and their value in pesos.
- The points come off the balance, so the initial payment stays the same. If the client pays in full at the start, they come off that payment.
- The points are deducted when the client approves the quotation, so the same points cannot be used on two orders. Any points left over stay for the next order.
- If the inquiry is cancelled, the points used on it go back to the client.
- Points do not expire and cannot be exchanged for cash, as in Regray.

### Reports

- Leads by source, and qualified versus lost with reasons
- Quoted versus approved value, and time waiting for owner approval
- Collections, outstanding balances and overdue balances
- Stock on hand, preorders and late arrivals
- Projects on time, delayed and completed

## Permissions

Permissions are granted to roles with Spatie, never to a user directly. Code checks the permission, so a role can be renamed without changing code.

| Action                                                                                      | Permission                  | Roles                                                                                                         |
| ------------------------------------------------------------------------------------------- | --------------------------- | ------------------------------------------------------------------------------------------------------------- |
| Claim a lead                                                                                | `leads.claim`               | Marketing                                                                                                     |
| Move a claimed lead to another Marketing user                                               | `leads.reassign`            | Administrator                                                                                                 |
| Link a client record to a new account                                                       | `clients.link`              | Administrator                                                                                                 |
| Record a client who has no account                                                          | `clients.create`            | Marketing                                                                                                     |
| Add notes to a lead, and mark it qualified or lost                                          | `leads.update`              | Marketing                                                                                                     |
| Open every inquiry                                                                          | `inquiries.view-all`        | Owner                                                                                                         |
| Create an inquiry                                                                           | `inquiries.create`          | Client, Marketing                                                                                             |
| Save products and manage folders                                                            | `saved.manage`              | Client                                                                                                        |
| Manage saved addresses                                                                      | `addresses.manage`          | Client                                                                                                        |
| Assign sales and draftsman, and create the group chat                                       | `inquiries.assign-staff`    | Marketing                                                                                                     |
| Replace the assigned sales person or draftsman                                              | `inquiries.replace-staff`   | Administrator                                                                                                 |
| Edit inquiry details until the client approves the quotation                                | `inquiries.edit`            | Client, Marketing, Sales                                                                                      |
| Cancel an unpaid inquiry                                                                    | `inquiries.cancel`          | Client until they approve the quotation, Sales after that, and Sales at any time for a client with no account |
| Update the status during negotiation, including On hold                                     | `inquiries.status.sales`    | Sales                                                                                                         |
| Log the negotiation as notes for a client with no account                                   | `inquiries.add-notes`       | Sales                                                                                                         |
| Create, submit, revise or withdraw a quotation                                              | `quotations.submit`         | Sales                                                                                                         |
| Approve or return a quotation                                                               | `quotations.decide`         | Owner, or their named backup                                                                                  |
| Name a backup approver                                                                      | `approvals.name-backup`     | Administrator                                                                                                 |
| Accept, decline or ask to revise a quotation                                                | `quotations.respond`        | Client                                                                                                        |
| Send billing statements, record payments with their invoices, pay approved refunds          | `payments.manage`           | Accounting                                                                                                    |
| Pay online                                                                                  | `payments.pay`              | Client                                                                                                        |
| Request a refund for a client and propose the amount                                        | `refunds.request`           | Sales                                                                                                         |
| Approve or decline a refund                                                                 | `refunds.decide`            | Owner, or their named backup                                                                                  |
| Verify an order and add a note                                                              | `orders.verify`             | Records Coordinator                                                                                           |
| Record a quotation, site visit or schedule approval a client gave outside the app           | `approvals.record`          | Records Coordinator                                                                                           |
| Create a job order, and update it after a revision                                          | `job-orders.create`         | Operations Coordinator                                                                                        |
| Manage the installer list and see installer schedules                                       | `installers.manage`         | Installation Coordinator                                                                                      |
| Assign or replace the installer of an inquiry                                               | `installers.assign`         | Installation Coordinator                                                                                      |
| List the materials the installer needs, and change them later                               | `materials.request`         | Installation Coordinator                                                                                      |
| Manage the inventory: add, adjust, return or mark damaged, and record preorders that arrive | `inventory.manage`          | Supply Operations                                                                                             |
| Release materials                                                                           | `materials.release`         | Supply Operations                                                                                             |
| Ask for an installer to be reassigned                                                       | `installers.request-change` | Project Coordinator                                                                                           |
| Book a showroom visit                                                                       | `bookings.create`           | Client, Marketing                                                                                             |
| Change or cancel a booking                                                                  | `bookings.update`           | Client, Marketing                                                                                             |
| Assign a booking to Sales                                                                   | `bookings.assign`           | Marketing, lead owner only                                                                                    |
| Approve or decline a booking                                                                | `bookings.confirm`          | Sales                                                                                                         |
| Mark a booking attended or not attended                                                     | `bookings.attend`           | Sales                                                                                                         |
| Book or change a site visit                                                                 | `site-visits.manage`        | Sales                                                                                                         |
| Confirm a site visit or ask for another date                                                | `site-visits.respond`       | Client                                                                                                        |
| Set the delivery date, and the dates of each project and the installer                      | `schedules.manage`          | Project Coordinator                                                                                           |
| Approve a schedule or ask for another date                                                  | `schedules.respond`         | Client                                                                                                        |
| Update project progress, mark projects finished with photos, and mark an inquiry Completed  | `inquiries.status.project`  | Project Coordinator                                                                                           |
| See the calendar                                                                            | `calendar.view`             | Client and all staff, each with only the schedules listed under Calendar                                      |
| Send messages, and edit or delete their own, in chats they belong to                        | `chats.send`                | Client and all staff. The lead owner only reads the group chat                                                |
| Start a direct chat with another staff member                                               | `chats.direct`              | All staff                                                                                                     |
| Read every group chat                                                                       | `chats.read-all`            | Owner                                                                                                         |
| Draft a quotation with AI                                                                   | `ai.quotations`             | Sales                                                                                                         |
| Ask AI for analytics                                                                        | `ai.analytics`              | Owner, Sales, Accounting                                                                                      |
| View reports                                                                                | `reports.view`              | Owner, Accounting                                                                                             |
| View and export the audit log for the whole system                                          | `audit.view`                | Owner, Administrator                                                                                          |
| Manage brands, products, services, website projects, prices and holidays                    | `catalog.manage`            | Administrator                                                                                                 |
| Manage accounts, roles, file limits, terms and legal pages                                  | `accounts.manage`           | Administrator                                                                                                 |
| Manage points, tiers and benefits                                                           | `loyalty.manage`            | Administrator                                                                                                 |
| See sign-ins, failed tasks and system health, and back up the database                      | `system.monitor`            | Administrator                                                                                                 |

Every action in the system needs a permission in this table. If a new feature has an action that is not listed, add it here before building it. Only these need none: browsing the public website, and managing one’s own account, such as the profile, password, two-factor, email switch and agreement to the Terms.

The Administrator has every permission in this table, including the approvals, so the Roles column lists who else has each one. As in Regray, the Administrator passes every permission check automatically. The system still checks that the earlier steps are done, and the audit log records everything the Administrator changes or approves.

On the Roles page, the Administrator changes what a role can do. A permission that opens a role’s own pages, or that is only for the Owner or the Administrator, is fixed. One that is used on another role’s pages is fixed for the rest, as it would do nothing for them. The menu shows only the pages the role’s permissions open.

### What each role can open

- **Client:** only their own inquiries, approved quotations, payments, schedules and points
- **Marketing:** unclaimed leads, and the leads they own with their inquiries
- **Sales and Draftsman:** inquiries they are assigned to
- **Accounting through Project Coordinator:** every inquiry that has reached their step, and its history
- **Owner:** every inquiry
- **Administrator:** everything in the system, with the right to change and approve it

The calendar can show the dates of an inquiry before a role can open it. The Calendar section lists whose dates each role sees.

### What the client sees of an inquiry

Staff, the owner and the Administrator see everything in an inquiry they can open. The client sees only what is meant for them, on the page, in the chat and in notifications. The server leaves the rest out, so hiding it on the page is not enough.

**Progress**

| Staff see                      | Client sees                                                                         |
| ------------------------------ | ----------------------------------------------------------------------------------- |
| Qualified                      | Inquiry received                                                                    |
| Site visited, if one is booked | Site visit, if one is booked                                                        |
| Owner approval                 | No step. It reads “Quotation being prepared” until the owner approves               |
| Client approval                | Your approval                                                                       |
| Payment                        | Payment                                                                             |
| Order check                    | No step. It reads “Order confirmed” once the Records Coordinator approves the order |
| Operations                     | Preparing, production and delivery, and installation if the order needs it          |
| Completed                      | Completed                                                                           |

**Details**

| Information                                         | Staff, owner and Administrator                      | Client                                                                            |
| --------------------------------------------------- | --------------------------------------------------- | --------------------------------------------------------------------------------- |
| Quotations                                          | Every revision, with drafts, returned and withdrawn | Only the latest one the owner approved                                            |
| A revision waiting for the owner                    | Yes                                                 | No. They still see the last approved one                                          |
| The owner’s decision on a quotation, and the reason | Yes                                                 | No                                                                                |
| Billing statements, payments and refunds paid       | Yes                                                 | Their own                                                                         |
| Site visit                                          | Yes                                                 | Its date and status                                                               |
| Schedule: delivery, project days and completion     | Yes                                                 | Yes, for the dates sent to them                                                   |
| Who the installer is                                | Yes                                                 | No                                                                                |
| Staff notes, and why a lead was lost                | Yes                                                 | No                                                                                |
| Why an inquiry is On hold or Delayed                | Yes                                                 | No. They see only the status                                                      |
| Order check and its note, job order, materials list | Yes                                                 | No                                                                                |
| History                                             | All of it                                           | Only changes to what they can see                                                 |
| Files                                               | All of them                                         | Their own, the quotation they can open, billing statements, invoices and receipts |

- In the chat, the card of a replaced quotation stays and is marked as replaced, but the client can no longer open it.

## Data model

The inquiry is the center of the database. One inquiry holds one to five projects at the same site, and a client can have many inquiries.

_Diagram: Every table group connects through the inquiry (main tables by group)_

The models are normalized to third normal form. Each table is one Laravel model, named in the singular, such as `Quotation` for `quotations`.

- Each table describes one thing, and each column holds one value.
- A fact is stored once. Other tables point to it with an id.
- A value that can be worked out from other rows is calculated, not stored.

Laravel’s default tables, including `users`, sessions, jobs and notifications, and Spatie’s role and permission tables are not listed. Every table also has the usual id and timestamps. Columns such as `created_by` and `owner_id` point to `users`.

### Clients and leads

| Table                   | Main columns                                                                                                                                      | What it holds                                                         |
| ----------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------- |
| `clients`               | user\_id, full\_name, company, created\_by                                                                                                        | Every client. user\_id is empty when they have no account             |
| `client_contacts`       | client\_id, type (phone, email), value                                                                                                            | One row per phone number or email                                     |
| `client_addresses`      | client\_id, label, barangay\_code, postal\_code, house\_number, street, landmark, latitude, longitude, contact\_name, contact\_phone, is\_default | Saved addresses. The city, province and region come from the barangay |
| `leads`                 | client\_id, owner\_id, claimed\_at                                                                                                                | One lead per client and the Marketing user who claimed it             |
| `lead_notes`            | lead\_id, user\_id, body                                                                                                                          | Marketing’s follow-up notes                                           |
| `showroom_bookings`     | lead\_id, booked\_by, sales\_id, starts\_at, ends\_at, status, notes                                                                              | Showroom visits                                                       |
| `saved_products`        | client\_id, product\_id                                                                                                                           | Products the client saved                                             |
| `saved_folders`         | client\_id, name                                                                                                                                  | The client’s folders                                                  |
| `saved_folder_products` | saved\_folder\_id, product\_id                                                                                                                    | Which products are in which folder                                    |

### Products and stock

| Table               | Main columns                                                                                                              | What it holds                                                                                                                                |
| ------------------- | ------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------- |
| `products`          | brand\_id, type (stone, furniture, supply), name, slug, description, is\_active                                           | Everything that can be saved, quoted or stocked. A supply can only be stocked, and has no brand.                                             |
| `stones`            | product\_id, stone\_type\_id, origin, size\_note                                                                          | Details only a stone has                                                                                                                     |
| `furniture`         | product\_id, furniture\_type\_id, is\_finished, table\_shape\_option\_id, table\_base\_design\_option\_id                 | Details only furniture has. Finished means a returned piece, ready to sell. The shape and base design are options of its service’s questions |
| `product_images`    | product\_id, file\_id, position                                                                                           | Product photos                                                                                                                               |
| `product_variants`  | product\_id, size\_id, thickness\_id, low\_stock\_level                                                                   | The sizes a product is sold in. For a supply, its low-stock level. For furniture, one row with no size that holds its price                  |
| `product_prices`    | product\_variant\_id, unit, price, effective\_from                                                                        | Prices of products. Furniture has one row with no size for its price                                                                         |
| `service_prices`    | service\_id, unit, price, effective\_from                                                                                 | Prices of services                                                                                                                           |
| `stock_items`       | product\_id, finish\_id, label, width, length, height, thickness, code, condition, condition\_note, returned\_inquiry\_id | One row per stone or returned piece of furniture, or one per kind of supply. An empty finish on a stone means not finished yet               |
| `stock_item_photos` | stock\_item\_id, file\_id, position                                                                                       | Photos of a stone or returned piece. The first is the main photo                                                                             |
| `stock_movements`   | stock\_item\_id, inquiry\_item\_id, project\_supply\_id, type, quantity, reason, user\_id, moved\_at                      | Every stock change: received, reserved, released, returned, adjusted or damaged                                                              |
| `preorders`         | inquiry\_item\_id, quantity, ordered\_at, expected\_at, arrived\_at                                                       | Stone a client is waiting for                                                                                                                |

### Catalog and services

These tables carry over from Regray and are kept on the Catalog administration pages. A row that something uses is switched off with `is_active` or archived with `archived_at`, never deleted.

_Diagram: What a service asks, and where the answers go_

```mermaid
erDiagram
    service_types ||--o{ services : groups
    services ||--o{ service_features : lists
    services ||--o{ service_stone_types : "made from"
    stone_types ||--o{ service_stone_types : "used by"
    services ||--o{ service_detail_fields : asks
    detail_fields ||--o{ service_detail_fields : "asked by"
    detail_fields ||--o{ detail_field_options : lists
    choices ||--o{ detail_field_options : "listed as"
    choices ||--o{ choice_services : "offered for"
    services ||--o{ choice_services : offers
    detail_fields ||--o{ detail_field_suggestions : suggests
    inquiry_projects }o--|| services : "service and application"
    inquiry_projects ||--o{ inquiry_answers : "project answers"
    detail_fields ||--o{ inquiry_answers : answers
    detail_field_options |o--o{ inquiry_answers : picked
    inquiry_projects ||--o{ inquiry_items : "stone rows"
    furniture }o--o| detail_field_options : "shape and base"
```

| Table                                                                                           | Main columns                                                                                                                                                                                                                                                                               | What it holds                                                                                      |
| ----------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------- |
| `brands`                                                                                        | slug, name, tagline, description, website\_url, logo\_file\_id, cover\_file\_id, is\_active, sort\_order                                                                                                                                                                                   | The brands                                                                                         |
| `brand_facts`                                                                                   | brand\_id, label, value, sort\_order                                                                                                                                                                                                                                                       | Short facts on a brand’s page                                                                      |
| `brand_makes`                                                                                   | brand\_id, name, sort\_order                                                                                                                                                                                                                                                               | What a brand makes, such as Kitchens                                                               |
| `brand_socials`                                                                                 | brand\_id, platform, url, sort\_order                                                                                                                                                                                                                                                      | A brand’s social links                                                                             |
| `stone_types`                                                                                   | slug, name, description, image\_file\_id, is\_backlit, is\_active, sort\_order, archived\_at                                                                                                                                                                                               | The kinds of stone. is\_backlit means its stones can be lit from behind                            |
| `finishes`, `edge_profiles`                                                                     | name, description, image\_file\_id, is\_advisory, is\_active, sort\_order, archived\_at                                                                                                                                                                                                    | Asked on a stone row. is\_advisory marks the “advise me” choice                                    |
| `applications`, `care_tips`                                                                     | name or tip, is\_active, archived\_at                                                                                                                                                                                                                                                      | Shown on a stone type’s pages                                                                      |
| `finish_stone_type`, `edge_profile_stone_type`, `application_stone_type`, `care_tip_stone_type` | stone\_type\_id, the other id, sort\_order                                                                                                                                                                                                                                                 | What each stone type offers and shows                                                              |
| `sizes`, `thicknesses`                                                                          | width, length, unit, or value, unit, is\_active, archived\_at                                                                                                                                                                                                                              | Shared sizes and thicknesses, one row each                                                         |
| `furniture_types`                                                                               | slug, name, is\_active, sort\_order, archived\_at                                                                                                                                                                                                                                          | The kinds of furniture                                                                             |
| `service_types`                                                                                 | slug, name, image\_file\_id, is\_active, sort\_order, archived\_at                                                                                                                                                                                                                         | The first choice of “What do you need?”                                                            |
| `services`                                                                                      | service\_type\_id, slug, name, description, image\_file\_id, requires\_stones, fulfillment (delivery\_or\_pickup, installed), delivery\_note, schedule\_note, lead\_days, is\_application, has\_applications, offers\_backlit, asks\_property\_type, is\_active, sort\_order, archived\_at | What a client can ask for. An application is a service row too                                     |
| `service_features`                                                                              | service\_id, position, text                                                                                                                                                                                                                                                                | What a service includes                                                                            |
| `service_stone_types`                                                                           | service\_id, stone\_type\_id                                                                                                                                                                                                                                                               | The stone types a service is made from                                                             |
| `detail_fields`                                                                                 | slug, name, scope (stone, project), answer\_type (choice, number, text, boolean), allows\_custom, custom\_label, custom\_hint, sort\_order, archived\_at                                                                                                                                   | The questions. A stone question is answered on each stone row, a project question once per project |
| `choices`                                                                                       | slug, name, description, image\_file\_id, kind (custom, advisory, stone, or none), size\_kind (diameter, width\_length), is\_active, sort\_order, archived\_at                                                                                                                             | The choices questions pick from, each written once                                                 |
| `choice_services`                                                                               | choice\_id, service\_id                                                                                                                                                                                                                                                                    | The services a choice is offered for. None means every service that asks a question listing it     |
| `detail_field_options`                                                                          | detail\_field\_id, choice\_id, sort\_order, archived\_at                                                                                                                                                                                                                                   | Which choices each question lists, in order. Its name, picture and kind come from the choice       |
| `detail_field_suggestions`                                                                      | detail\_field\_id, value, note, sort\_order                                                                                                                                                                                                                                                | Sample answers shown beside a number or text question, such as “12 – 1.2m x 2.8m”                  |
| `service_detail_fields`                                                                         | service\_id, detail\_field\_id, is\_required, sort\_order                                                                                                                                                                                                                                  | Which questions each service asks, in order                                                        |
| `product_prices`, `service_prices`                                                              | listed under Products and stock                                                                                                                                                                                                                                                            | The prices                                                                                         |

- A question lists at most one custom choice and one “advise me” choice.
- A service that needs no stones has no stone types and asks no stone question.
- A stone question becomes a column of `inquiry_items`, such as finish\_id or thickness. A project question is saved in `inquiry_answers`.

### Inquiries

| Table                    | Main columns                                                                                                                                             | What it holds                                                                                                                                                  |
| ------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `inquiries`              | reference, client\_id, source, property\_type, delivery\_method, target\_date, status, created\_by                                                       | Details shared by all its projects                                                                                                                             |
| `inquiry_addresses`      | inquiry\_id, then the same columns as a saved address without the label and default                                                                      | The site address as it was when the inquiry was sent                                                                                                           |
| `inquiry_projects`       | inquiry\_id, position, name, service\_id, application\_id, wants\_stone\_advice, notes, started\_at, finished\_at, checked\_assignment\_id               | One to five projects. The last column is the installer who checked its stone and furniture                                                                     |
| `inquiry_project_brands` | inquiry\_project\_id, brand\_id                                                                                                                          | Preferred brands. None means No preference                                                                                                                     |
| `inquiry_items`          | inquiry\_project\_id, position, product\_id, finish\_id, edge\_profile\_id, width, length, size\_unit, thickness, thickness\_unit, is\_backlit, quantity | Stones and furniture requested, one row per stone row of the form. The same stone appears twice only with a different finish, edge, size, thickness or backlit |
| `inquiry_answers`        | inquiry\_project\_id, detail\_field\_id, option\_id or value                                                                                             | Answers to the project questions a service asks. value holds a number, text, yes or no, or what a custom choice means                                          |
| `inquiry_project_files`  | inquiry\_project\_id, file\_id, type (client file, completion photo)                                                                                     | Files of a project                                                                                                                                             |
| `inquiry_staff`          | inquiry\_id, user\_id, role (sales, draftsman), assigned\_by, assigned\_at, removed\_at, reason                                                          | Who is assigned, and who was replaced                                                                                                                          |
| `inquiry_decisions`      | inquiry\_id, decision (qualified, lost), reason, decided\_by, decided\_at                                                                                | Marketing’s decision                                                                                                                                           |
| `inquiry_notes`          | inquiry\_id, user\_id, body                                                                                                                              | Staff notes, such as a negotiation outside the app                                                                                                             |
| `inquiry_status_history` | inquiry\_id, status, reason, changed\_by, changed\_at                                                                                                    | Every status the inquiry has had                                                                                                                               |
| `site_visits`            | inquiry\_id, booked\_by, starts\_at, ends\_at, visited\_at, cancelled\_at                                                                                | Site visits. A new date is a new row                                                                                                                           |
| `site_visit_responses`   | site\_visit\_id, decision, reason, preferred\_at, recorded\_by, responded\_at, proof\_file\_id                                                           | The client’s confirmation, or request for another date                                                                                                         |

### Quotations

| Table                      | Main columns                                                                                                                                                                         | What it holds                                                                                       |
| -------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------- |
| `quotations`               | inquiry\_id, revision, source (ai, upload), discount, vat\_rate, total, valid\_until, letter\_subject, opening\_message, revision\_reason, created\_by, submitted\_at, withdrawn\_at | One row per revision                                                                                |
| `quotation_items`          | quotation\_id, inquiry\_item\_id, unit, quantity, unit\_price                                                                                                                        | Priced stones and furniture. The project comes from the inquiry item                                |
| `quotation_fees`           | quotation\_id, inquiry\_project\_id, type, description, amount                                                                                                                       | Delivery, installation and other fees. inquiry\_project\_id is empty for a fee on the whole inquiry |
| `quotation_terms`          | quotation\_id, position, body                                                                                                                                                        | The other terms printed on that quotation                                                           |
| `quotation_term_templates` | position, body                                                                                                                                                                       | The current wording, edited in settings                                                             |
| `quotation_files`          | quotation\_id, file\_id, type (letter)                                                                                                                                               | The quotation letter                                                                                |
| `quotation_approvals`      | quotation\_id, decision, reason, decided\_by, decided\_at                                                                                                                            | The owner’s decision                                                                                |
| `quotation_responses`      | quotation\_id, decision, reason, recorded\_by, responded\_at, proof\_file\_id                                                                                                        | The client’s decision                                                                               |
| `approval_backups`         | owner\_id, backup\_id, starts\_at, ends\_at                                                                                                                                          | Who approves while the owner is away                                                                |

### Payments, refunds and points

| Table                     | Main columns                                                                                                                                                    | What it holds                                                                                 |
| ------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------- |
| `quotation_payment_steps` | quotation\_id, position, name, value\_type (percent, amount), value                                                                                             | The payment schedule of a quotation. The last step is what is left                            |
| `payment_requests`        | quotation\_id, quotation\_payment\_step\_id, type (step, added initial), amount, requested\_by, billing\_file\_id, cancelled\_at                                | Each billing statement Accounting sent                                                        |
| `payments`                | payment\_request\_id, method, amount, reference\_number, received\_at, confirmed\_at, recorded\_by, receipt\_file\_id, invoice\_file\_id, corrects\_payment\_id | Online and in-person payments. A correction is a new row                                      |
| `payment_checkouts`       | payment\_id, checkout\_session\_id, status, card\_brand, card\_last4, expires\_at                                                                               | PayMongo details of an online payment                                                         |
| `paymongo_webhook_events` | event\_id, type, payload, processed\_at                                                                                                                         | Signed messages from PayMongo, each handled once                                              |
| `refunds`                 | quotation\_id, type (cancellation, revision), amount, reason, requested\_by, decision, decision\_reason, decided\_by, decided\_at                               | Each refund. The inquiry comes from the quotation                                             |
| `refund_payments`         | refund\_id, payment\_id, amount, paid\_by, paid\_at, proof\_file\_id                                                                                            | Which payment the money was returned from                                                     |
| `order_verifications`     | inquiry\_id, verified\_by, verified\_at, note                                                                                                                   | The Records Coordinator’s check                                                               |
| `loyalty_tiers`           | name, lifetime\_from, rate, archived\_at                                                                                                                        | Silver, Gold, Platinum and Black at the start                                                 |
| `loyalty_benefits`        | name, loyalty\_tier\_id, is\_active, archived\_at                                                                                                               | What each tier gets, as the Rewards page lists it                                             |
| `loyalty_entries`         | client\_id, inquiry\_id, type (earned, used, returned, removed, opening), points, point\_value                                                                  | Every change to a client’s points. An opening entry holds the points brought over from Regray |

### Job orders, installers and schedules

| Table                       | Main columns                                                                                                                              | What it holds                                                                                                                     |
| --------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------- |
| `job_orders`                | inquiry\_id, number, file\_id, created\_by, issued\_at                                                                                    | One job order per inquiry                                                                                                         |
| `job_order_items`           | job\_order\_id, inquiry\_item\_id, quantity, cutting\_notes                                                                               | What to prepare. The release itself is a stock movement                                                                           |
| `project_supplies`          | inquiry\_project\_id, product\_id, quantity, came\_back, added\_by, created\_at                                                           | Supplies the installer needs for a project. The release itself is a stock movement                                                |
| `installers`                | name, phone (unique), is\_active                                                                                                          | Installer list                                                                                                                    |
| `installer_assignments`     | inquiry\_id, installer\_id, starts\_on, ends\_on, assigned\_by, removed\_at, removal\_reason                                              | Who installs which inquiry and when. Only one per inquiry has no removed\_at                                                      |
| `installer_change_requests` | installer\_assignment\_id, requested\_by, reason, resolved\_at                                                                            | Requests to reassign an installer                                                                                                 |
| `schedules`                 | inquiry\_id, version, delivery\_starts\_at, delivery\_ends\_at, installer\_starts\_on, installer\_ends\_on, reason, created\_by, sent\_at | Each version of the schedule sent to the client. The installer's days are kept here only while they wait for approval of a change |
| `schedule_projects`         | schedule\_id, inquiry\_project\_id, starts\_on, ends\_on                                                                                  | Target dates of each project                                                                                                      |
| `schedule_extra_days`       | schedule\_project\_id, work\_date                                                                                                         | Sundays and holidays added as working days                                                                                        |
| `schedule_responses`        | schedule\_id, decision, reason, preferred\_on, recorded\_by, responded\_at, proof\_file\_id                                               | The client’s decision on each version                                                                                             |
| `holidays`                  | holiday\_date, name                                                                                                                       | Days skipped when a duration is counted, and closed for showroom visits                                                           |

### Chat

| Table                  | Main columns                                                                     | What it holds                                                      |
| ---------------------- | -------------------------------------------------------------------------------- | ------------------------------------------------------------------ |
| `conversations`        | type (team, inquiry group, staff), client\_id, inquiry\_id                       | client\_id is for the team chat and inquiry\_id for the group chat |
| `conversation_members` | conversation\_id, user\_id, role, last\_read\_message\_id, muted\_at, left\_at   | Who is in the chat and what they have read                         |
| `messages`             | conversation\_id, sender\_id, type, body, reply\_to\_id, edited\_at, deleted\_at | Messages                                                           |
| `message_files`        | message\_id, file\_id                                                            | Files sent in a message                                            |
| `message_cards`        | message\_id, subject\_type, subject\_id                                          | The quotation, payment, schedule or status a card shows            |

### Accounts, files, history and AI

| Table                       | Main columns                                                                             | What it holds                                                                                                                                                                                    |
| --------------------------- | ---------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `user_profiles`             | user\_id, phone, photo\_file\_id, must\_change\_password, deactivated\_at, delete\_after | Extra account details. The phone is for staff, since a client’s is in `client_contacts`. delete\_after is set when a client deactivates their own account, and empty when the Administrator does |
| `social_accounts`           | user\_id, provider, provider\_user\_id                                                   | Google sign-in                                                                                                                                                                                   |
| `failed_sign_ins`           | user\_id, email, is\_code, ip\_address, user\_agent                                      | Refused sign-ins, kept for 30 days. Never the password. What was typed as the email is kept only when it is an email address                                                                     |
| `legal_documents`           | type (terms, privacy, refund), version, body, published\_at                              | Every version of the three policies                                                                                                                                                              |
| `terms_acceptances`         | user\_id, legal\_document\_id, source, ip\_address, accepted\_at                         | Who agreed to which version                                                                                                                                                                      |
| `email_preferences`         | user\_id, is\_on, source, ip\_address, changed\_at                                       | Every change of the email switch. The latest row is the current setting                                                                                                                          |
| `files`                     | disk, path, original\_name, mime\_type, size\_bytes, uploaded\_by                        | Every file once. Other tables point to it                                                                                                                                                        |
| `audit_logs`                | user\_id, role, event, subject\_type, subject\_id, reason, ip\_address, created\_at      | One row per change                                                                                                                                                                               |
| `audit_log_values`          | audit\_log\_id, field, old\_value, new\_value                                            | Each field that changed                                                                                                                                                                          |
| `settings`                  | name, value                                                                              | Limits and other settings the Administrator can edit                                                                                                                                             |
| `assistant_conversations`   | user\_id, title, pinned\_at                                                              | AI chats                                                                                                                                                                                         |
| `assistant_messages`        | assistant\_conversation\_id, role, body, status, model, input\_tokens, output\_tokens    | AI questions and answers                                                                                                                                                                         |
| `assistant_message_sources` | assistant\_message\_id, position, type, title, reference                                 | The records an answer came from                                                                                                                                                                  |

### Kept from Regray

These small reference tables carry over as they are:

- Brands with their facts and social links, and the website’s finished projects
- Stone types, finishes, edge profiles, sizes, thicknesses and furniture types
- Services, service types, applications, the questions each service asks, the choices library and which services each choice is offered for
- The Philippine regions, provinces, cities, barangays and postal codes

### Calculated, not stored

| Value                                                         | Worked out from                                                       |
| ------------------------------------------------------------- | --------------------------------------------------------------------- |
| Lead status                                                   | Whether the lead has an owner, and the latest decision on its inquiry |
| Payment status, amount paid and balance                       | The approved quotation, confirmed payments, refunds and points used   |
| Stock available, reserved, released or damaged                | Stock movements                                                       |
| Whether an item is a preorder                                 | Whether it has a row in `preorders`                                   |
| Whether a quotation is waiting, approved, replaced or expired | Its approvals, responses, later revisions and valid\_until            |
| Duration of a project or visit                                | Its start and end, without Sundays and holidays unless added          |
| Points available and loyalty tier                             | Loyalty entries and completed inquiries                               |

### Copies kept on purpose

These repeat a value that exists elsewhere, because the record must not change later or is read very often:

- `inquiry_addresses` keeps the address as sent, even if the client edits the saved one.
- `quotation_items` and `quotation_terms` keep the prices and wording the client approved.
- `quotations.total` keeps the approved amount.
- `loyalty_entries.point_value` keeps what a point was worth on that day.
- `audit_logs.role` keeps the person’s role at that time.
- `inquiries.status` repeats the latest row of `inquiry_status_history`, so lists load fast. Both are saved together.

## Notifications and audit log

Each handoff notifies the next role, and every change in the system is logged permanently.

### Notifications

All of these appear in the app. Some also go by email, as listed under Email notifications.

When a step waits for 24 hours, the system reminds the person or role it is waiting for. Supply Operations is reminded about materials to release, including those added or changed after the first release, materials to take back, and returns to check, once for each change. Returns are timed from when the refund was paid, or from the owner’s decision if nothing is paid back. The Installation Coordinator is also reminded about a request for another installer, and the Project Coordinator about dates to set and an order whose projects are all finished but which is not Completed. A preorder that is past its arrival date reminds Supply Operations and Sales once, and again if a new date is missed.

| Event                                                            | Who is notified                                                                                                                                      |
| ---------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- |
| New chat or inquiry with no owner                                | All Marketing                                                                                                                                        |
| Lead qualified and staff assigned                                | Sales, Draftsman, Client                                                                                                                             |
| Quotation or revision submitted                                  | Owner, or their named backup                                                                                                                         |
| Quotation returned by the owner                                  | Sales                                                                                                                                                |
| Quotation approved by the owner                                  | Client, Sales, Draftsman, and the Records Coordinator if the client has no account                                                                   |
| Quotation approved by the client                                 | Accounting, Sales                                                                                                                                    |
| Client asks for changes to the quotation, or declines it         | Sales, Draftsman                                                                                                                                     |
| Inquiry cancelled                                                | Client, Marketing, Sales, Draftsman, and the Operations, Installation and Project Coordinators if the order reached them                             |
| Billing statement sent                                           | Client                                                                                                                                               |
| Payment confirmed                                                | Client, Sales, and the Records Coordinator for an initial payment                                                                                    |
| Order verified                                                   | Operations Coordinator                                                                                                                               |
| Job order uploaded                                               | Installation Coordinator, or Supply Operations if there is no installation                                                                           |
| Job order updated after a revision                               | Installation Coordinator, Supply Operations and Project Coordinator, if the order reached them                                                       |
| Installer assigned and materials list submitted                  | Supply Operations                                                                                                                                    |
| Supplies added, changed or removed after the release             | Supply Operations                                                                                                                                    |
| Payment or revision creates a preorder                           | Supply Operations                                                                                                                                    |
| Preorder arrival date changed                                    | Client, Sales                                                                                                                                        |
| A saved stone is back in stock                                   | Every client who saved it                                                                                                                            |
| Preorder item arrived                                            | Operations Coordinator, Sales, and the Project Coordinator if the order reached them                                                                 |
| Held piece damaged or missing, with none to replace it           | Sales, Supply Operations                                                                                                                             |
| Client cannot approve because the stock is gone                  | Sales, and Supply Operations if the order is paid, once for each quotation                                                                           |
| Supply at or below its low-stock level                           | Supply Operations                                                                                                                                    |
| Preorder past its arrival date                                   | Supply Operations, Sales                                                                                                                             |
| Materials released                                               | Project Coordinator                                                                                                                                  |
| Schedule set or changed                                          | Client, Installation Coordinator, Sales                                                                                                              |
| Schedule approved, or another date requested                     | Project Coordinator, Installation Coordinator, Sales                                                                                                 |
| Inquiry delayed                                                  | Client, Owner, Sales                                                                                                                                 |
| Target completion passed, project unfinished                     | Project Coordinator                                                                                                                                  |
| No new dates a day after Delayed                                 | Project Coordinator                                                                                                                                  |
| Work moved to another status, put on hold or resumed             | Client, without the reason                                                                                                                           |
| Inquiry completed                                                | Client, Owner, Sales, Accounting                                                                                                                     |
| Showroom visit booked by a client, or declined by Sales          | Lead owner, or all Marketing if the lead is unclaimed                                                                                                |
| Showroom visit assigned                                          | Sales                                                                                                                                                |
| Showroom visit approved, changed or cancelled                    | Client, Marketing, Sales                                                                                                                             |
| A part of the system, an automatic job or a backup stops working | Administrator, only under the bell                                                                                                                   |
| Holiday added on a date with a showroom visit                    | Lead owner, or all Marketing if the lead is unclaimed                                                                                                |
| Site visit booked or changed                                     | Client, Draftsman, and the Records Coordinator if the client has no account                                                                          |
| Site visit confirmed, or another date requested                  | Sales, Draftsman                                                                                                                                     |
| Installer change requested                                       | Installation Coordinator                                                                                                                             |
| Only the installer’s days changed                                | Installation Coordinator                                                                                                                             |
| Installer replaced                                               | Project Coordinator, if the order reached them                                                                                                       |
| Refund requested                                                 | Owner, or their named backup, and the Operations, Installation and Project Coordinators if the order reached them, to stop work                      |
| Refund approved or declined                                      | Client, Sales, Accounting, Supply Operations, and the Operations, Installation and Project Coordinators if it is declined and the order reached them |
| Refund paid                                                      | Client, Sales                                                                                                                                        |
| A client already on file registers an account                    | Administrator                                                                                                                                        |

### Email notifications

Every user has a switch in Account & Security: **Email me about new messages and updates**. When it is on, those notifications also go to their email. When it is off, they still appear in the app.

| Email                                                                                           | Who gets it            | When it is sent          |
| ----------------------------------------------------------------------------------------------- | ---------------------- | ------------------------ |
| New chat messages                                                                               | Clients and staff      | Only if the switch is on |
| A saved stone is back in stock                                                                  | Clients                | Only if the switch is on |
| Work handed to them, and 24-hour reminders                                                      | Staff                  | Only if the switch is on |
| Verify email, reset password                                                                    | Everyone               | Always                   |
| Inquiry received, every status change the client can see, and a new arrival date for a preorder | Client                 | Always                   |
| Quotation or schedule waiting for approval                                                      | Client                 | Always                   |
| Billing statements, payments received, payment reminders and refunds                            | Client                 | Always                   |
| Showroom and site visit updates and reminders                                                   | Client                 | Always                   |
| Quotation or refund waiting for a decision                                                      | Owner, or their backup | Always                   |

- The switch is off for clients until they turn it on, either when they register or later. It is on for staff until they turn it off.
- Emails go only to a verified address. A client without an account gets none, so Sales updates them directly.
- A chat email waits 60 minutes for clients and 3 minutes for staff. It is not sent if they open the chat first, and several unread messages in one chat send one email.
- A muted chat sends no emails.
- Each email says what happened, shows the inquiry reference and has a button that opens the right page. The person must sign in to see it.
- If an email fails, the system tries again. The notification in the app is not affected.

### Audit log

Each entry records who did it, their role, what changed, the old and new values, the reason, the date and time, and the IP address. Nobody can edit or delete an entry, including the Administrator.

Each type of change has its own history:

| History          | What it records                                                                                                                                                                                                                                                                                                                                                                              |
| ---------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Status           | Every change of lead, inquiry and payment status, with the status before and after                                                                                                                                                                                                                                                                                                           |
| Payment          | Billing statements, online and in-person payments, receipts, corrections, refunds and the balance after each one                                                                                                                                                                                                                                                                             |
| Approval         | Owner and client decisions on quotations, order verification and its note, client decisions on site visits and schedules, owner decisions on refunds, and who the owner’s backup was                                                                                                                                                                                                         |
| Quotation        | Every revision with its items and total, who submitted it, and AI drafts                                                                                                                                                                                                                                                                                                                     |
| Schedule         | Showroom bookings, site visits, dates, durations and installer assignments, with the old and new values and the reason                                                                                                                                                                                                                                                                       |
| Inventory        | Stock added, reserved, released, returned, adjusted or damaged, and preorder dates and arrivals                                                                                                                                                                                                                                                                                              |
| Inquiry and lead | Claims, staff assignments, edits to details, and notes                                                                                                                                                                                                                                                                                                                                       |
| File             | Every upload, replacement and removal, including job orders                                                                                                                                                                                                                                                                                                                                  |
| Chat             | Edited and deleted messages, and members added or removed                                                                                                                                                                                                                                                                                                                                    |
| Loyalty          | Points earned, used, returned and removed, and the inquiry they were used on. Opening points entered or removed, with the reason                                                                                                                                                                                                                                                             |
| Account          | Sign-ins, agreement to the Terms, changes to the email switch, and changes to accounts, roles, permissions and settings. Also drafts and versions of the legal pages, devices signed out and two-factor turned off by the Administrator, failed tasks tried again or dismissed, and backups asked for. A change to a saved address, name, email or phone number is logged without showing it |

- The inquiry page shows every history as one timeline, or one history at a time, such as payments only.
- The progress on the inquiry page has the site visit as a step only when Sales has booked one. A cancelled visit takes the step out again.
- The Owner and Administrator also have a log page for the whole system, with filters by history, person, inquiry and date, and an export to Excel.
- Automatic changes, such as a confirmed PayMongo payment, are logged as made by the system.
- A change and its log entry are saved together, so nothing changes without a record.
- A wrong payment is corrected with a new entry, never by editing the old one.

## System requirements

These apply to the whole system. The limits are Regray’s current settings and can be changed.

- **Devices:** every page works on phones, tablets and computers.
- **Money and time:** amounts are in Philippine pesos, and dates and times are in Philippine time.
- **Files:** up to 10 files of 10 MB each for every project (PDF, PNG, JPG), and up to 50 MB in one chat message. The Administrator can change these on the File limits page, up to what PHP takes on the server (`max_file_uploads`, `upload_max_filesize` and `post_max_size`). One save of an inquiry takes as many new files as `max_file_uploads` for all its projects together: 20 on a standard server. The form stops at that number, and the server refuses a save whose files did not all arrive. Set `max_file_uploads` to 50 to let five projects send 10 files each in one save. Quotation letters and the photos of the website and the inventory keep 10 MB. Files are private and open through links that expire after 5 minutes.
- **Privacy:** clients accept the Terms when they register, and personal data follows the Data Privacy Act of 2012. A client’s account is erased 30 days after they deactivate it. One with an inquiry, booking or chat is kept, with its project and payment records.
- **Backups:** the database is backed up daily at 2:00 AM and kept for 30 days. The Administrator can also make one on the System health page. `pg_dump` makes the copies (its path is `DB_PG_DUMP`), and they stay in `backups` on the private disk of the same server, so a copy must also go to another place. Uploaded files are not in them. A restore is tested before launch.
- **System health:** every 5 minutes the system checks the database, live updates, the queue worker, PayMongo, email and file storage, and shows the last run of each automatic job. A result older than 15 minutes shows as Not checked.
- **Failed tasks:** emails, payment messages and notifications that failed after every try are kept for 7 days. The Administrator can try them again or dismiss them. A payment is never counted twice. A payment message that is not handled after 2 hours is read again every 5 minutes, however old it is, until it is handled or dismissed.
- **Sign-ins:** the Administrator sees every signed-in device, and can sign one out or all of a person’s. Signing out one also ends “Remember me” on the person’s others. This needs `SESSION_DRIVER=database`.
- **Two people at once:** when two users act on the same lead, approval, payment or slab, the first one counts and the second sees what changed.
- **Security:** repeated sign-in, registration, chat and payment attempts are limited.
- **Testing:** every approval gate and every permission has an automated test before release.

## Technology and reuse from Regray

The new project uses the same stack as Regray, including PostgreSQL. Regray's searches, indexes and triggers can be reused where a table stays the same. The tables in the data model need new migrations.

| Layer                  | Technology                                                                          |
| ---------------------- | ----------------------------------------------------------------------------------- |
| Backend                | Laravel 13 on PHP 8.3 or later                                                      |
| Frontend               | React 19, TypeScript, Inertia.js 3, Tailwind CSS 4, Vite                            |
| Database               | PostgreSQL 17                                                                       |
| Local development      | Laravel Sail, which runs the app, PostgreSQL and Redis in Docker                    |
| Roles and permissions  | Spatie Laravel Permission 8                                                         |
| Sign-in                | Laravel Fortify with two-factor, and Laravel Socialite for Google OAuth             |
| Real-time (WebSockets) | Laravel Reverb as the WebSocket server, with Laravel Echo in the browser            |
| Background jobs        | Laravel queues, with Redis and Horizon in production                                |
| Email                  | Laravel notifications sent in the background through an SMTP service, such as Brevo |
| Online payments        | PayMongo hosted checkout and signed webhooks                                        |
| Maps and addresses     | Mapbox, with the official Philippine list of regions, cities and barangays (PSGC)   |
| AI                     | Claude, through the Anthropic PHP SDK                                               |
| Files                  | Private S3-compatible storage with expiring links                                   |

### AI skills for development

These help the developer build the system with Claude Code. They are not part of the system that clients and staff use. Commands that start with `/` are typed inside Claude Code, and the others in the terminal. The commands were checked on December 17, 2026.

| Skill                            | What it helps with                                                                            | Install                                                                                                                 |
| -------------------------------- | --------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| Wayfinder, through Laravel Boost | Typed links between Laravel routes and React. Boost also adds the Inertia and Tailwind skills | `composer require laravel/boost --dev` then `php artisan boost:install`                                                 |
| Superpowers                      | Planning, test-first coding and debugging                                                     | `/plugin install superpowers@claude-plugins-official`                                                                   |
| GSD Core (Get Shit Done)         | Splitting big work into planned phases                                                        | `npx @opengsd/gsd-core@latest`                                                                                          |
| Ponytail                         | Simpler code, by reusing what already exists                                                  | `/plugin marketplace add DietrichGebert/ponytail` then `/plugin install ponytail@ponytail`                              |
| UI UX Pro Max                    | Styles, colors, fonts and layout rules                                                        | `/plugin marketplace add nextlevelbuilder/ui-ux-pro-max-skill` then `/plugin install ui-ux-pro-max@ui-ux-pro-max-skill` |
| Impeccable                       | Reviewing and polishing screens                                                               | `npx impeccable install`                                                                                                |
| Taste                            | Less generic landing pages                                                                    | `npx skills add https://github.com/Leonxlnx/taste-skill --skill design-taste-frontend`                                  |
| Playwright                       | Testing the system in a browser                                                               | `npm install -g @playwright/cli@latest` then `playwright-cli install --skills`                                          |
| Browser Use                      | Letting the AI click through pages and fill in forms                                          | `npx skills add https://github.com/browser-use/browser-use --skill browser-use`                                         |
| Graphify                         | A map of the code that the AI can search                                                      | `uv tool install graphifyy` then `graphify install --project`                                                           |
| Claude-Mem                       | Remembering earlier work sessions                                                             | `npx claude-mem install`                                                                                                |

- Do not install `get-shit-done-cc`. It is the old Get Shit Done package, whose owner abandoned it. GSD Core is the community’s replacement.
- Superpowers and GSD Core both control how work is planned. Use one of them for each task.
- Taste, Impeccable and UI UX Pro Max all give design advice. Choose one as the main guide, so the screens look consistent.
- Keep Claude-Mem’s cloud sync off, so work notes stay on the developer’s computer.
- Use Playwright and Browser Use only on the local or test system, with made-up clients and PayMongo’s test mode.
- These are made by different people and run on the developer’s computer. Check each one’s official page before installing or updating it.

### What carries over

| Area                            | Regray today                                                                               | New project                                                                                                                                                           |
| ------------------------------- | ------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Team chat and claiming          | One client thread, claimed for good by one Marketing user                                  | Reuse, and let the Administrator move a lead                                                                                                                          |
| Lead decision                   | Won or lost                                                                                | Qualified or lost                                                                                                                                                     |
| Outside inquiries               | Sales or Marketing records a walk-in, with no lead                                         | Marketing records it, and it gets a lead                                                                                                                              |
| Several projects in one inquiry | One to five projects at one site, with one quotation and one status                        | Reuse, and add a schedule for each project and one installer for the inquiry                                                                                          |
| Saved items and folders         | Saved products, up to 50 folders and a quote from a folder                                 | Reuse                                                                                                                                                                 |
| Saved addresses                 | Up to five addresses with a Mapbox pin and a default                                       | Reuse, and add the house number, street, landmark and contact person                                                                                                  |
| Terms and policies              | Three pages, with a record of who agreed to which version                                  | Reuse, update the wording, and ask clients to agree again when the Terms change                                                                                       |
| Email notifications             | A switch for chat messages and updates. Inquiry, payment and visit emails are always sent  | Reuse, and add emails for schedules, refunds, staff handoffs and restocked stones                                                                                     |
| Group chat                      | One sales and one technical staff per inquiry                                              | Reuse, with a draftsman                                                                                                                                               |
| Owner approval                  | Approve, reject with a reason, withdraw                                                    | Reuse                                                                                                                                                                 |
| Client approval                 | Sales records it by marking the inquiry won                                                | The client approves the quotation and the schedule in the app                                                                                                         |
| Payments                        | PayMongo, cash, bank transfer and check                                                    | Reuse                                                                                                                                                                 |
| Payment terms                   | Full payment, or 70% before installation is scheduled and 30% after                        | Decided in each quotation: an initial payment, then the balance after completion. The quotation letter and the Terms page in the new system show no fixed percentages |
| Refunds                         | Sales requests, Accounting pays                                                            | Reuse, and add the owner’s approval and the stock check                                                                                                               |
| Order verification              | None                                                                                       | New                                                                                                                                                                   |
| Job order                       | Uploaded by Sales when the inquiry is won                                                  | Uploaded by the Operations Coordinator after verification                                                                                                             |
| Operations                      | One Logistics role                                                                         | Split into Operations, Supply, Installation and Project roles                                                                                                         |
| Inventory and preorder          | None                                                                                       | New                                                                                                                                                                   |
| Installers                      | None                                                                                       | New                                                                                                                                                                   |
| Scheduling                      | Showroom visits, deliveries and installations                                              | Reuse showroom booking. Add site visits, and durations, target dates and installer conflicts for projects                                                             |
| AI quotation                    | Drafts the letter but leaves prices blank, because Regray stores no prices                 | Reuse, and add prices                                                                                                                                                 |
| AI analytics                    | Assistant for Administrator, Owner and Sales                                               | Reuse, and add stock and project data                                                                                                                                 |
| Loyalty points                  | Tiers and points. Clients ask to use at least 1,000 points, and staff approve each request | Reuse the tiers, rates and 1,000-point minimum, and apply the points automatically to the next order                                                                  |
| Audit log                       | Covers inquiry edits and schedules. Statuses and payments have separate histories          | A history for every type of change, shown together as one timeline                                                                                                    |

## Build order

Each step can be tested on its own before the next one starts. After step 6, the whole process works from the first inquiry to the final payment.

| Step                                | What to build                                                                                                                                     | Ready when                                                       |
| ----------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------- |
| 1. Foundation                       | Project setup with Laravel Sail and the AI skills, accounts, sign-in, Terms, roles and permissions, files, notifications, email and the audit log | Each role signs in and opens only what it is allowed to          |
| 2. Products and stock               | Brands, products, services, prices, inventory and the public website                                                                              | A stone shows as in stock or Available to order                  |
| 3. Leads and inquiries              | Saved items and addresses, chat, claiming, inquiries, showroom bookings and site visits                                                           | An inquiry is claimed and qualified, and has its group chat      |
| 4. Quotations                       | AI draft, upload, quotation letter, owner approval, client approval and revisions                                                                 | The client sees only what the owner approved, and can approve it |
| 5. Payments                         | Billing statements, PayMongo, in-person payments, refunds and order verification                                                                  | A paid order reaches For job order                               |
| 6. Operations                       | Job orders, installers, material release, schedules, completion and the balance                                                                   | An order reaches Completed and Fully paid                        |
| 7. Points, AI analytics and reports | Loyalty points, analytics and reports                                                                                                             | Points are used automatically, and the figures match the records |
| 8. Move from Regray                 | Copying the data, testing the copy and switching over                                                                                             | Totals match in both systems                                     |

The notifications, permissions, audit log entries and tests for a feature are built together with that feature.

## Moving from Regray

Clients, catalog, points and open inquiries move to the new system before Regray is switched off. Open inquiries bring their chats, files, payments, bookings and history. Clients bring their saved products, folders and addresses. Everyone keeps their email switch setting, and clients agree to the updated Terms the first time they sign in.

### Inquiry statuses

| Status in Regray                                                                    | Status in the new system                                                 |
| ----------------------------------------------------------------------------------- | ------------------------------------------------------------------------ |
| Pending, Negotiation, Site visited, On hold, Quoted, Delayed, For refund, Cancelled | The same status                                                          |
| Revision                                                                            | Quoted, because the revised quotation is already with the client         |
| Won, not yet paid                                                                   | Awaiting payment                                                         |
| Order received, Measure                                                             | Assigning installers, or Preparing materials if there is no installation |
| Sourcing                                                                            | Sourcing                                                                 |
| Production, Quality check                                                           | Production                                                               |
| Ready, Dispatched                                                                   | For delivery                                                             |
| Installation                                                                        | Ongoing                                                                  |
| Closed                                                                              | Completed                                                                |

### Staff roles

| Role in Regray                                     | Role in the new system                                                                                             |
| -------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------ |
| Marketing, Sales, Owner, Accounting, Administrator | The same role                                                                                                      |
| Technical                                          | Draftsman                                                                                                          |
| Logistics                                          | Operations Coordinator, Supply Operations, Installation Coordinator or Project Coordinator, chosen for each person |
| Inspector, Service Coordinator                     | Not carried over. Each person gets another role or their account is deactivated                                    |

The Records Coordinator is new, so someone has to be given that role.

### Rules for the move

- Approvals already given in Regray count as given, so a project in progress does not go back a step.
- Regray does not store points. It calculates them from each client’s fully paid inquiries, so completed inquiries move too, as read-only records. The points a client has left are entered once as their opening points. A wrong entry can be removed with a reason, and entered again, until the client’s points change.
- Regray has no installer records. The Installation Coordinator assigns one installer to every open inquiry that still needs installation.
- Regray has no stock or price records. Supply Operations counts the stock and the Administrator enters the prices on the product and service forms before launch.
- The move is tested on a copy first. Clients, inquiries, payments and points are compared between the two systems before the switch.
