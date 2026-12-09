# PRA Module — User Guide (`docs/pra/user-guide.md`)

## For Business Requesters
1. **Create & Save Draft:** Go to **Product & Project Risk → New Request**. Fill in Current Process, Proposed Process, Justification, Impact Summary, Affected Applications (from the structured inventory), Proposed Options (if comparing alternatives), and Supporting Documents. Click **Save as Draft** to resume later (only you can see drafts).
2. **Submit & Track:** Click **Submit Request** to receive your unique `PRA-YYYY-NNNN` reference code, start the SLA clock, and receive an acknowledgement notification.
3. **Withdraw:** Submitted requests can be withdrawn within the configured withdrawal window (default 24 hours) before risk review begins.
4. **Respond to Clarifications:** If the risk team requests clarification (`pending_requester_input`), reply directly on the Request Detail screen to resume the SLA clock.
5. **View & Download Final Report:** Once published, view the approved report on-screen and download it as **PDF** or **Word (.docx)**. You can also post follow-up queries or click **Resubmit Revised Proposal** to link a new cycle.

## For Risk Analysts & Approvers
1. **Queue & Assignment:** Open **Analyst Queue** to claim or review auto-routed requests. Multiple analysts (Primary + Specialist) can collaborate with separate attribution.
2. **Augment & Generate AI Draft:** Add structured Key Considerations, supplementary documents, methodology (`ScoringProfile`), and library links, then click **Generate AI Draft**.
3. **Edit & Finalise:** Edit findings inline (preserving the immutable `ai_draft` version), submit AI quality feedback, and click **Finalise Report** to route through approval.
4. **Approve / Return / E-Sign:** Approvers review at `/pra/approval/{uuid}` (Low/Medium → Manager; High/Critical → CRO → Risk Committee), add pre-go-live conditions, re-authenticate to apply their SHA-256 PDF e-signature, or reject with a mandatory reason back to `analyst_drafting`.
