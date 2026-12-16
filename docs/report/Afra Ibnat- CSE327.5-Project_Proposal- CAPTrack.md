

## **North South University** 

Course: CSE327 (Software Engineering) Section: 5 Semester: Fall 2026 

Project Proposal Report 

# **CAPTrack** 

Cross-Team ACM Operations Management System 

A web application that helps the Corporate, Admin and Provision teams (ACM CAP Force) of the NSU ACM Student Chapter track every sponsor and booth, from the first proposal to the day it leaves campus. 

Faculty: A.K.M Iqtidar Newaz 

#### **Group Members** 

|**Name**|**Student ID**|
|---|---|
|Afra Ibnat|2423047042|



### **1. Project Description** 

##### **1.1 Background** 

The NSU ACM Student Chapter runs several flagship events every year. For each event, the chapter invites sponsors and booths to set up on our campus. Three teams look after these guests together: Corporate, Admin and Provision. Together, they are called the ACM CAP Force. 

Every sponsor passes through the three teams in order: 

- **Corporate** contacts the sponsor, sends the proposal letter, and agrees on the amount they will pay and the days they will come. Corporate also notes who will come from the sponsor's side and what items they will bring. 

- **Admin** applies to the Student Affairs office for the sponsor's approval, applies to the Operations and Management office for permission for the items and logistics support, and collects the entry and exit gate passes for each event day. 

- **Provision** picks a booth spot in the university's second-floor arena, sets up tables, chairs, shades, electricity lines and appliances, and makes sure the sponsor enters and leaves campus safely with the gate passes. 

##### **1.2 The problem** 

When one or two sponsors are coming, the teams can keep track through group chats and spreadsheets. Before a flagship event, however, we often handle many sponsors within a few weeks. The details then end up scattered across chats, files and people's memory, and simple questions become hard to answer: 

- Which step is this sponsor at right now? 

- Which members from each team are in charge of this sponsor? 

- Has Student Affairs approved it yet? Has the gate pass been collected? 

- Is everything ready before the sponsor arrives on campus? 

A missed step usually shows up on the event day itself: a sponsor waiting at the gate without a pass, or items that were never approved. The teams also lose time asking each other for updates. 

##### **1.3 What CAPTrack will do** 

CAPTrack is a simple web application that gives every sponsor one shared page. All three teams work from the same record, and each team updates only its own part. It has five goals: 

1. **One place for sponsor details.** The contact person, agreed amount, event days, the people coming, the list of items they bring, their setup needs and whether they need electricity are entered once and seen by everyone. 

2. **The stage at a glance.** Every sponsor is always in one of six stages (Figure 1). A dashboard groups all sponsors by stage, so anyone can see where each sponsor stands. 

3. **Clear ownership.** The coordinator assigns members from each team to each sponsor, so everyone knows who is in charge. Each member also sees a list of their own sponsors. 

4. **A record of every change.** Every update is saved with the member's name and the time, so the teams no longer have to chase each other for news. 

2 

5. **Fewer mistakes.** A deal cannot be finalized with missing details, a sponsor cannot become Ready while an approval is pending, and an arrival cannot be recorded without an entry pass. 

CAPTrack does not apply for any permission. Admin members still apply to the university offices themselves; they then log each request and its status (Submitted, Approved or Rejected) in CAPTrack, so that the whole CAP Force can see it. 

##### **1.4 How a sponsor moves through CAPTrack** 



<!-- Start of picture text -->
Stage 1 Stage 2 Stage 3 Stage 4 Stage 5 Stage 6<br>Negotiation Approval Logistics Ready On Campus Completed<br>Corporate Admin Provision Admin (gate passes) Provision<br>A sponsor can be cancelled at any stage before On Campus.<br><!-- End of picture text -->

**Figure 1.** The six stages of a sponsor and the team in charge of each stage. 

**Table 1. What happens in each stage** 

|**Stage**|**Team**|**What happens**|**Moves to the next stage when**|
|---|---|---|---|
|**1.**<br>**Negotiation**|Corporate|The proposal is sent and the amount<br>and days are agreed. The people<br>coming, the items and the setup needs<br>are recorded.|Corporate presses_Finalize Deal_and<br>all required details are filled in.|
|**2. Approval**|Admin|Admin applies to the Student Affairs<br>and the Operations & Management<br>offices in person, then logs each<br>request and its status.|Both are logged as Approved.|
|**3. Logistics**|Provision|A booth location is picked for each<br>event day from a drop-down list, and<br>the tables, chairs, shades, electricity<br>and appliances are arranged.|Every event day has a location,<br>Provision marks the setup as<br>arranged, and every team has at<br>least one assigned member.|
|**4. Ready**|Admin|Admin collects the entry and exit gate<br>passes for each event day and logs<br>them.|Provision records the sponsor's<br>arrival on the first event day.|
|**5. On Campus**|Provision|The sponsor is on campus. Provision<br>records arrival and departure each day.|Departure is recorded on the last<br>event day.|
|**6. Completed**|None|The visit is over. The record stays for<br>future events.|This is the final stage.|



Stages 2 to 6 change by themselves when the checklist for the current stage is complete, so nobody has to remember to update them. If Corporate changes the event days or items after finalizing, the sponsor goes back to Approval, because the approvals must cover the new details. 

3 

### **2. End Users** 

CAPTrack is an internal tool for the ACM CAP Force. It has four kinds of users. All of them share the same basic features (log in, view the dashboard, search sponsors, view their own sponsors); each team then has its own tasks. 

**Table 2. Users of CAPTrack** 

|**User**|**Who they are**|**What they do in CAPTrack**|
|---|---|---|
|**Coordinator**|The head or heads of the<br>CAP Force|Creates member accounts, assigns members from each<br>team to each sponsor, and watches the overall progress.|
|**Corporate member**|Members of the<br>Corporate team|Adds sponsors; records the deal, event days, people, items<br>and setup needs; finalizes or cancels deals.|
|**Admin member**|Members of the Admin<br>team|Logs the Student Affairs approval, the Operations &<br>Management permission, and the entry and exit gate<br>passes.|
|**Provision member**|Members of the<br>Provision team|Picks a booth location for each event day, marks the setup<br>as arranged, and records arrival and departure.|



Everyone can **see** every sponsor and every team's progress, but people can only **change** their own team's part. Sponsors and university offices do not use CAPTrack; CAP Force members enter all the information. 

### **3. Functional Requirements** 

The functional requirements below describe what CAPTrack must do. They are kept small on purpose, so that the system can be built and tested within the semester. 

**Table 3. Functional requirements** 

|**ID**|**Requirement**|**Description**|**Used by**|
|---|---|---|---|
|FR-01|**Log in and log out**|Members log in with an email and password. Each account<br>belongs to one team, or is the Coordinator.|All users|
|FR-02|**Team-based access**|Everyone can view all sponsors. A member can only change<br>their own team's part of a sponsor.|All users|
|FR-03|**Manage members**|Create, edit and deactivate member accounts and set each<br>member's team.|Coordinator|
|FR-04|**Add sponsors**|Add a sponsor or booth with its organization name, contact<br>person, phone and email. A new sponsor starts in the<br>Negotiation stage.|Corporate|
|FR-05|**Record deal details**|Record the agreed amount, the event days, the people<br>coming (name and phone), the items they will bring (typed<br>as a list, one per line), their setup needs, and whether they<br>need electricity.|Corporate|



4 

|FR-06|**Finalize or cancel a**<br>**deal**|Finalize the deal once the details are complete; if anything is<br>missing, CAPTrack lists it. Cancel a sponsor at any time<br>before it arrives.|Corporate|
|---|---|---|---|
|FR-07|**Assign members**|Assign one or more members from each team to a sponsor.<br>Each member sees a "My Sponsors" list.|Coordinator|
|FR-08|**Log approvals**|For the Student Affairs approval and the Operations &<br>Management permission, log the date the request was<br>submitted and its status (Not Submitted, Submitted,<br>Approved, Rejected). CAPTrack does not send any request.|Admin|
|FR-09|**Log gate passes**|Log the entry and exit pass status (Not Requested,<br>Requested, Issued) for each event day.|Admin|
|FR-10|**Choose booth**<br>**location**|Pick a location for each event day from a drop-down list:<br>NAC-Front, NAC-Middle, NAC-Back, SAC-Front, SAC-Middle<br>or SAC-Back.|Provision|
|FR-11|**Mark setup as**<br>**arranged**|Mark the setup as arranged once the listed tables, chairs,<br>shades and appliances, and an electricity line if needed, are<br>ready.|Provision|
|FR-12|**Record arrival and**<br>**departure**|Record the arrival and departure time for each event day.<br>This is only allowed once the matching gate pass is issued.|Provision|
|FR-13|**Automatic stage**<br>**tracking**|Move a sponsor to the next stage when its checklist is<br>complete. Show each team's missing items, and flag a<br>rejected approval.|System|
|FR-14|**Dashboard, search**<br>**and filter**|Show all sponsors grouped by stage with their assigned<br>members. Search by name; filter by stage, team, event date,<br>location or member.|All users|
|FR-15|**Activity log**|Save every change with who made it and when, and show<br>the history on the sponsor's page.|System|



##### **3.1 Business rules** 

CAPTrack checks these rules every time data is saved: 

1. A deal can only be finalized when the agreed amount, at least one event day and at least one representative are recorded. 

2. "Submitted" is not the same as "Approved". Only an approved request counts in the checklist. 

3. A sponsor becomes Ready only when both approvals are approved, every event day has a location, the setup is marked as arranged, and each team has at least one assigned member. 

4. An arrival can only be recorded if that day's entry pass is issued, and a departure only if the exit pass is issued. 

5. If the event days or items change after the deal is finalized, the sponsor returns to the Approval stage. 

6. Records are never deleted. A sponsor is cancelled instead. 

5 

### **4. Non-Functional Requirements** 

The non-functional requirements describe how well CAPTrack must work. The targets are sized for a student club: around 100 sponsors and 60 members in a busy event season. 

**Table 4. Non-functional requirements** 

|**ID**|**Quality**|**Requirement**|
|---|---|---|
|NFR-01|**Usability**|Plain labels and one page per sponsor with all of its details. Choices such as<br>location and status are drop-down lists. A common update takes no more<br>than three clicks from the dashboard.|
|NFR-02|**Performance**|The dashboard and sponsor pages load within 2 seconds with 100 sponsors<br>and 60 members.|
|NFR-03|**Security**|Only logged-in members can see any data. Passwords are stored hashed,<br>never as plain text. Team rights are checked on the server, not only by hiding<br>buttons.|
|NFR-04|**Data integrity**|Required fields are checked before saving. A failed save leaves nothing half-<br>saved. Records are cancelled, not deleted.|
|NFR-05|**Reliability**|The stage shown is the same on every page. The database is backed up before<br>each flagship event.|
|NFR-06|**Compatibility**|Works on recent versions of Chrome, Firefox, Edge and Safari, on both laptop<br>and phone screens.|
|NFR-07|**Maintainability**|All stage rules live in one C++ module (CAP Core), so a rule changes in one<br>place. Code is kept on GitHub with a README.|
|NFR-08|**Testability**|CAP Core is unit tested with Google Test, and the web application with<br>PHPUnit.|



### **5. GitHub Repository** 

<u>https://github.com/afraibnat-16/ CSE327-Project-Cross-Team-Club-Operations-Management-System</u> 

6 

### **6. System Design** 

##### **6.1 Tentative system architecture** 

CAPTrack is planned as a three-tier web application. Web pages (Blade and Tailwind CSS) run in the browser; a Laravel (PHP) application handles login, team checks and data; and a MySQL database stores the records. A small C++ module, CAP Core, holds the stage rules and the design patterns from the course (Facade, Observer and Singleton). This plan may change as we build the system. 

**Table 5. Tentative technology stack** 

|**Part**|**Technology**|**Used for**|
|---|---|---|
|**Web pages**|HTML, Blade templates,<br>Tailwind CSS|The screens for each team, on laptop and<br>phone|
|**Web application**|PHP with Laravel|Login, team checks, forms, saving and<br>reading data|
|**Stage rules and design**<br>**patterns**|C++17, compiled with g++|StageTracker, the observers and<br>ActivityLogger|
|**Database**|MySQL|Members, sponsors, approvals, event days<br>and the activity log|
|**Testing**|Google Test, PHPUnit|Testing the C++ core and the web application|
|**Version control**|Git and GitHub|Sharing code and tracking changes|



7 

##### **6.2 Entity relationship (ER) diagram** 

_Sponsor_ is at the centre of the database. The items a sponsor brings, its setup needs and whether it needs electricity are stored as fields of _Sponsor_ ; items are typed as a list, one per line. Each sponsor also has its representatives, its two approvals and its event days. The booth location is a drop-down field of _EventDay_ rather than a separate table, because all booths are placed in the second-floor arena. _Assignment_ links members to sponsors, because one member can handle many sponsors and one sponsor has members from all three teams. 



<!-- Start of picture text -->
Representative Assignment Member<br>PK rep_id INT PK assignment_id INT PK member_id INT<br>FK sponsor_id INT FK sponsor_id INT holds name VARCHAR<br>name VARCHAR FK member_id INT UQ email VARCHAR<br>phone VARCHAR team ENUM password_hash VARCHAR<br>duty VARCHAR team ENUM<br>role ENUM<br>sends<br>handled through<br>makes<br>Sponsor<br>PK sponsor_id INT<br>organization_name VARCHAR<br>Approval type ENUM ActivityLog<br>contact_person VARCHAR<br>PK approval_id INT PK log_id INT<br>needs contact_phone VARCHAR logs<br>FK sponsor_id INT FK sponsor_id INT<br>contact_email VARCHAR<br>office ENUM FK member_id INT<br>agreed_amount DECIMAL<br>status ENUM action VARCHAR<br>items TEXT<br>submitted_on DATE created_at DATETIME<br>setup_needs TEXT<br>requires_electricity BOOLEAN<br>setup_arranged BOOLEAN<br>stage ENUM<br>visits on<br>EventDay<br>PK day_id INT<br>FK sponsor_id INT<br>event_date DATE<br>location ENUM location is a drop-down:<br>entry_pass ENUM NAC-Front, NAC-Middle, NAC-Back,<br>SAC-Front, SAC-Middle, SAC-Back<br>exit_pass ENUM<br>arrived_at DATETIME<br>left_at DATETIME<br>Notation: exactly one zero or many PK primary key · FK foreign key · UQ unique<br><!-- End of picture text -->

**Figure 2.** ER diagram of the CAPTrack database (crow's foot notation). 

8 

##### **6.3 Use-case diagram** 

_CAP Member_ stands for any logged-in member and holds the shared use cases; the four team actors inherit them. «include» marks a check that always runs as part of another use case. 



<!-- Start of picture text -->
CAPTrack<br>Log in<br>View stage dashboard<br>View sponsor page and activity log<br>CAP Member<br>Search and filter sponsors<br>View my assigned sponsors<br>Add sponsor or booth<br>Record deal details (amount, days,<br>people, items)<br>«include»<br>Finalize deal Check required details<br>Corporate Member<br>Cancel sponsor<br>Log Student Affairs approval status<br>Log Operations & Management<br>permission status<br>Admin Member<br>Log entry and exit gate passes<br>Choose booth location for an event day<br>Mark setup as arranged<br>Provision Member «include»<br>Record arrival and departure Check gate pass is issued<br>Manage member accounts<br>Assign members to a sponsor<br>Coordinator<br><!-- End of picture text -->

**Figure 3.** Use-case diagram of CAPTrack. 

9 

##### **6.4 Class diagram** 



<!-- Start of picture text -->
«enumeration»<br>Approval<br>Stage «enumeration»<br>- approvalId: int BoothLocation<br>NEGOTIATIONAPPROVAL - office: Office NAC_FRONT<br>LOGISTICSREADY - repId: int Representative - status: ApprovalStatus- submittedOn: Date NAC_MIDDLENAC_BACK<br>ON_CAMPUS - name: String + markSubmitted(on: Date): void SAC_FRONT<br>COMPLETED + markApproved(): void SAC_MIDDLE<br>- phone: String<br>CANCELLED + markRejected(): void SAC_BACK<br>0..* 0..2<br>1 1<br>Member Sponsor EventDay<br>- memberId: int - sponsorId: int 1 0..* - dayId: int<br>- name: String 1 0..* Assignment 0..* 1 - organizationName: String visits on - eventDate: Date<br>- email: String - type: SponsorType - location: BoothLocation<br>- passwordHash: String holds - assignmentId: int for - contactPerson: String - entryPass: PassStatus<br>- team: Team<br>- team: Team - contactPhone: String - exitPass: PassStatus<br>- duty: String<br>- role: Role - agreedAmount: double - arrivedAt: DateTime<br>- items: String - leftAt: DateTime<br>+ login(email, password): bool<br>- setupNeeds: String<br>+ logout(): void + setLocation(l: BoothLocation): void<br>- requiresElectricity: bool<br>+ getMySponsors(): List<Sponsor> + setEntryPass(p: PassStatus): void<br>- setupArranged: bool<br>1 - stage: Stage + setExitPass(p: PassStatus): void<br>+ recordArrival(): void<br>+ finalizeDeal(): void + recordDeparture(): void<br>+ cancel(): void<br>+ markSetupArranged(): void<br>makes + changeStage(to: Stage): void<br>+ missingDetails(): List<String><br>about 1 «checks and updates»<br>0..* 0..*<br>ActivityLog CAP Core (C++)<br>- logId: int «Singleton» «Facade»<br>- action: String- createdAt: DateTime «creates» «creates» ActivityLogger «interface» StageTracker<br>- instance: ActivityLogger StageObserver 0..* - observers: List<StageObserver><br>+ getInstance(): ActivityLogger + onStageChanged(s: Sponsor, to: Stage): void notifies + update(s: Sponsor): Stage<br>+ record(s: Sponsor, action: String): void + checklist(s: Sponsor): List<String><br>+ onStageChanged(s: Sponsor, to: Stage): void + attach(o: StageObserver): void<br>MemberNotifier<br>+ onStageChanged(s: Sponsor, to: Stage): void<br><!-- End of picture text -->

**Figure 4.** Class diagram. Filled diamonds show parts that exist only as part of a sponsor. The classes inside the CAP Core (C++) frame hold the stage rules: StageTracker (Facade) notifies StageObserver objects (Observer), and ActivityLogger is a Singleton. 

10 

##### **6.5 Sequence diagrams** 



<!-- Start of picture text -->
:SponsorController :Sponsor :StageTracker :ActivityLogger<br>Corporate Member<br>1: finalizeDeal(sponsorId) 1: finalizeDeal(sponsorId)<br>2: checkTeam(CORPORATE)<br>3: missingDetails() 3: missingDetails()<br>4: missing list 4: missing list<br>alt [nothing is missing]<br>5: finalizeDeal() 5: finalizeDeal()<br>6: «create» Student Affairs and O&M records 6: «create» Student Affairs and O&M records<br>:Approval<br>7: update(sponsor) 7: update(sponsor)<br>8: changeStage(APPROVAL) 8: changeStage(APPROVAL)<br>9: onStageChanged(sponsor, APPROVAL) 9: onStageChanged(sponsor, APPROVAL)<br>10: APPROVAL 10: APPROVAL<br>11: deal finalized 11: deal finalized<br>[some details are missing]<br>12: show the missing details 12: show the missing details<br><!-- End of picture text -->

**Figure 5.** A Corporate member finalizes a deal. If nothing is missing, the two approval records are created and StageTracker moves the sponsor to the Approval stage; otherwise the missing details are listed. 

11 



<!-- Start of picture text -->
:ApprovalController :Approval :StageTracker :Sponsor :ActivityLogger<br>Admin Member<br>1: updateStatus(id, APPROVED) 1: updateStatus(id, APPROVED)<br>2: checkTeam(ADMIN)<br>3: markApproved() 3: markApproved()<br>4: saved 4: saved<br>5: record(sponsor, "Student Affairs approved") 5: record(sponsor, "Student Affairs approved")<br>6: update(sponsor) 6: update(sponsor)<br>7: getApprovals() 7: getApprovals()<br>8: both approvals 8: both approvals<br>alt [both approvals are APPROVED]<br>9: changeStage(LOGISTICS) 9: changeStage(LOGISTICS)<br>10: onStageChanged(sponsor, LOGISTICS) 10: onStageChanged(sponsor, LOGISTICS)<br>[one approval still pending]<br>Stage stays at APPROVAL<br>11: current stage 11: current stage<br>12: updated sponsor page 12: updated sponsor page<br><!-- End of picture text -->

**Figure 6.** An Admin member logs that the Student Affairs approval was granted. When both approvals are in, StageTracker moves the sponsor to the Logistics stage and the change is logged. 

12 



<!-- Start of picture text -->
:EventDayController :EventDay :StageTracker :Sponsor :ActivityLogger<br>Provision Member<br>1: recordArrival(dayId) 1: recordArrival(dayId)<br>2: checkTeam(PROVISION)<br>3: getEntryPass() 3: getEntryPass()<br>4: passStatus 4: passStatus<br>alt [passStatus = ISSUED]<br>5: recordArrival() 5: recordArrival()<br>6: update(sponsor) 6: update(sponsor)<br>7: changeStage(ON_CAMPUS) 7: changeStage(ON_CAMPUS)<br>8: onStageChanged(sponsor, ON_CAMPUS) 8: onStageChanged(sponsor, ON_CAMPUS)<br>9: ON_CAMPUS 9: ON_CAMPUS<br>10: arrival saved 10: arrival saved<br>[entry pass not issued]<br>11: error: "Entry pass not issued yet" 11: error: "Entry pass not issued yet"<br><!-- End of picture text -->

**Figure 7.** A Provision member records a sponsor's arrival. The arrival is saved only if the entry pass for that day has been issued; the sponsor then moves to the On Campus stage. 

13 

