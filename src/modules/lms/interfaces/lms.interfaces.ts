import {OutputRef} from '@angular/core';
import {Observable} from 'rxjs';
/**
 * @module ModuleLMS
 */

/**
 * the answer of the backend when a training launch is started
 */
export interface LMSUnitLaunchI {
    /**
     * the login url at the LTI tool the browser opens
     */
    url: string;
}

/**
 * one question of the closing assessment, without its right answer
 */
export interface LMSAssessmentQuestionI {
    /**
     * the question
     */
    question: string;
    /**
     * the four options
     */
    options: string[];
}

/**
 * the open assessment the backend writes for a unit progress
 */
export interface LMSAssessmentI {
    /**
     * the questions in the order the answers are sent back
     */
    questions: LMSAssessmentQuestionI[];
    /**
     * the right answers needed to pass
     */
    passMark: number;
}

/**
 * the result of the submitted answers
 */
export interface LMSAssessmentResultI {
    /**
     * the right answers
     */
    correct: number;
    /**
     * the questions
     */
    total: number;
    /**
     * the right answers needed to pass
     */
    passMark: number;
    /**
     * true when the unit is completed
     */
    passed: boolean;
    /**
     * the index of the right option per question
     */
    rightOptions: number[];
}

/**
 * the step the assessment modal shows
 */
export type LMSAssessmentStepT = 'loading' | 'questions' | 'submitting' | 'result' | 'error';

/**
 * one answered question of a submitted assessment attempt
 */
export interface LMSAssessmentAttemptQuestionI {
    /**
     * the question
     */
    question: string;
    /**
     * the four options
     */
    options: string[];
    /**
     * the index of the option the participant chose
     */
    chosen: number;
    /**
     * the index of the right option
     */
    right: number;
}

/**
 * a submitted attempt of the assessment as kept on the unit progress
 */
export interface LMSAssessmentAttemptI {
    /**
     * when it was submitted, UTC in database format
     */
    date: string;
    /**
     * the right answers
     */
    correct: number;
    /**
     * the questions
     */
    total: number;
    /**
     * the right answers needed to pass
     */
    passMark: number;
    /**
     * true when the attempt completed the unit
     */
    passed: boolean;
    /**
     * the answered questions
     */
    questions: LMSAssessmentAttemptQuestionI[];
}

/**
 * the status of a unit progress
 */
export type LMSUnitProgressStatusT = 'locked' | 'open' | 'booked' | 'in_progress' | 'completed' | 'failed';

/**
 * the delivery of a course unit
 */
export type LMSUnitDeliveryT = 'online_lti' | 'classroom' | 'self_study' | 'skill_assessment' | 'questionnaire';

/**
 * what the participant can do next on a unit
 */
export type LMSUnitActionT = 'launch' | 'assessment' | 'questionnaire' | 'book' | 'checkin' | 'read' | null;

/**
 * a session of a classroom unit as the booking modal shows it
 */
export interface LMSUnitSessionI {
    /**
     * the id of the session
     */
    id: string;
    /**
     * the date, time and location of the session
     */
    label: string;
    /**
     * the free seats, or full
     */
    seatsLabel: string;
    /**
     * true when the enrollment holds a seat of the session
     */
    isBooked: boolean;
    /**
     * true when the participant can book a seat
     */
    canBook: boolean;
}

/**
 * what the next step of a unit for its participant depends on: the unit, the enrollment and, for a classroom unit, its sessions and the attendances of the enrollment
 */
export interface LMSUnitActionContextI {
    /**
     * the course unit
     */
    unit: LMSRecordT;
    /**
     * the enrollment of the progress
     */
    enrollment: LMSRecordT;
    /**
     * the sessions of a classroom unit, empty for other deliveries
     */
    sessions: LMSRecordT[];
    /**
     * the attendances of the enrollment, empty for other deliveries
     */
    attendances: LMSRecordT[];
}

/**
 * the answer of the backend to a booking
 */
export interface LMSSessionBookingI {
    /**
     * the id of the attendance holding the seat
     */
    attendanceId: string;
    /**
     * the booked seats of the session
     */
    booked: number;
    /**
     * the seats of the session
     */
    capacity: number;
}

/**
 * the answer of the backend to a check-in
 */
export interface LMSSessionCheckinI {
    /**
     * the id of the attendance
     */
    attendanceId: string;
    /**
     * the name of the session
     */
    session: string;
    /**
     * the time of the check-in, UTC
     */
    checkinAt: string;
}

/**
 * the step the check-in page shows
 */
export type LMSSessionCheckinStepT = 'checking' | 'done' | 'error';

/**
 * one stage of the status path of an enrollment
 */
export interface LMSEnrollmentStageI {
    /**
     * the status value
     */
    status: string;
    /**
     * the label of the status
     */
    label: string;
    /**
     * true for the stages before the current one
     */
    isDone: boolean;
    /**
     * true for the current stage
     */
    isCurrent: boolean;
}

/**
 * a related record as the related endpoint returns it, with its fields by name
 */
export type LMSRecordT = Record<string, string | number | null>;

/**
 * the entries of the series modal the sessions are created from
 */
export interface LMSSessionSeriesI {
    /**
     * the id of the classroom unit
     */
    unitId: string;
    /**
     * the day of the first session
     */
    firstDate: LMSMomentI;
    /**
     * the start time of every session
     */
    startTime: LMSMomentI;
    /**
     * the length of a session in minutes
     */
    duration: number;
    /**
     * the number of sessions
     */
    count: number;
    /**
     * the days between two sessions
     */
    interval: number;
    /**
     * the location of the sessions
     */
    location: string;
    /**
     * the seats of every session
     */
    capacity: number;
}

/**
 * a classroom unit the series modal offers
 */
export interface LMSClassroomUnitI {
    /**
     * the id of the unit
     */
    id: string;
    /**
     * the name of the unit
     */
    name: string;
    /**
     * the default seats of its sessions
     */
    capacity: number;
}

/**
 * the part of a moment the series modal reads from the date and the time inputs
 */
export interface LMSMomentI {
    /**
     * the moment formatted
     * @param format
     */
    format(format?: string): string;
    /**
     * true when the moment is a valid date
     */
    isValid(): boolean;
}

/**
 * a document of a self-study unit with its released revision and the confirmation of the participant
 */
export interface LMSUnitDocumentI {
    /**
     * the id of the unit document
     */
    id: string;
    /**
     * the id of the document
     */
    documentId: string;
    /**
     * the name of the document
     */
    name: string;
    /**
     * the latest released revision, null when the document has none
     */
    revisionId: string | null;
    /**
     * the number of the released revision
     */
    revision: string | null;
    /**
     * read_confirmation: confirmed by the participant, opened: confirmed by opening it
     */
    completionMode: 'read_confirmation' | 'opened';
    /**
     * when the participant confirmed it, UTC; null when not yet
     */
    confirmedAt: string | null;
    /**
     * true once every document before it is confirmed
     */
    isUnlocked: boolean;
}

/**
 * a skill the course of an enrollment grants, and what the completion does to it
 */
export interface LMSSkillPreviewEntryI {
    /**
     * the name of the skill, a label of the skill tree
     */
    name: string;
    /**
     * the level the course grants
     */
    grantedLevel: string;
    /**
     * the level the participant holds, null when none
     */
    currentLevel: string | null;
    /**
     * the expiry of the held skill, null when none
     */
    validUntil: string | null;
    /**
     * the level after the completion
     */
    levelAfter: string;
    /**
     * the expiry after the completion, null when none
     */
    validUntilAfter: string | null;
    /**
     * new, raised or kept
     */
    outcome: 'new' | 'raised' | 'kept';
}

/**
 * the skill preview of an enrollment
 */
export interface LMSSkillPreviewI {
    /**
     * false when the participant holds no skills
     */
    holdsSkills: boolean;
    /**
     * true once the enrollment is completed and the skills are applied
     */
    isApplied: boolean;
    /**
     * the granted skills
     */
    skills: LMSSkillPreviewEntryI[];
}

/**
 * a row of the skill preview with its labels
 */
export interface LMSSkillPreviewRowI {
    /**
     * the translated name of the skill
     */
    name: string;
    /**
     * the granted level
     */
    grantedLevel: string;
    /**
     * the current level, or a dash
     */
    currentLevel: string;
    /**
     * the level after the completion, with the outcome
     */
    levelAfter: string;
    /**
     * the outcome label
     */
    outcome: string;
    /**
     * the expiry in the format of the user, or a dash
     */
    validUntil: string;
}

/**
 * the config of the enrollment summary of a course
 */
export interface LMSEnrollmentSummaryConfigI {
    /**
     * the module filter of the overdue enrollments
     */
    overduefilter: string;
    /**
     * the name of the tab that lists all enrollments of the course
     */
    tab: string;
}

/**
 * one figure of the enrollment summary of a course
 */
export interface LMSEnrollmentFigureI {
    /**
     * the label of the figure
     */
    label: string;
    /**
     * the number of enrollments
     */
    count: number;
    /**
     * true for a figure that needs attention, shown in the error colour
     */
    isAlert: boolean;
}

/**
 * the answer of the related records endpoint with getcount
 */
export interface LMSRelatedCountI {
    /**
     * the number of related records
     */
    count: number;
}

/**
 * one unit of an enrollment as step of the progress indicator
 */
export interface LMSProgressStepI {
    /**
     * the number of the unit in the sequence
     */
    number: number;
    /**
     * done: completed, current: open or worked on, todo: locked
     */
    state: 'done' | 'current' | 'todo';
    /**
     * the fill of the circle
     */
    background: string;
    /**
     * the border of the circle
     */
    border: string;
    /**
     * the colour of the number
     */
    color: string;
}

/**
 * a step of a participant on a unit as the steps service runs it
 */
export interface LMSStepI {
    /**
     * what to do
     */
    type: Exclude<LMSUnitActionT, null>;
    /**
     * the unit progress the step works on
     */
    progressId?: string;
    /**
     * the course unit of the step
     */
    unitId?: string;
    /**
     * the enrollment, to book a session
     */
    enrollmentId?: string;
    /**
     * the session to check in for or to book
     */
    sessionId?: string;
    /**
     * the name of the unit, the title of the launch
     */
    unitName?: string;
    /**
     * true when an online unit opens in a new window instead of the modal
     */
    isLaunchedInWindow?: boolean;
}

/**
 * a session of a classroom unit in the learning of the current user
 */
export interface LMSMySessionI {
    /**
     * the id of the session
     */
    id: string;
    /**
     * the start, UTC
     */
    dateStart: string;
    /**
     * the end, UTC
     */
    dateEnd: string;
    /**
     * the location
     */
    location: string;
    /**
     * the full name of the trainer, empty when none
     */
    trainer: string;
    /**
     * the seats
     */
    capacity: number;
    /**
     * the booked seats
     */
    booked: number;
    /**
     * booked, attended or completed (by the trainer completing the session) when the enrollment holds a seat, else null
     */
    attendance: 'booked' | 'attended' | 'completed' | null;
    /**
     * true when the session is open for enrollment and has free seats
     */
    isBookable: boolean;
}

/**
 * a unit of an enrollment in the learning of the current user
 */
export interface LMSMyUnitI {
    /**
     * the id of the unit progress
     */
    progressId: string;
    /**
     * the id of the course unit
     */
    unitId: string;
    /**
     * the place of the unit in the course
     */
    sequence: number;
    /**
     * the name of the unit
     */
    name: string;
    /**
     * the delivery of the unit
     */
    delivery: LMSUnitDeliveryT;
    /**
     * the status of the progress
     */
    status: LMSUnitProgressStatusT;
    /**
     * the completion date, null when not completed
     */
    dateCompleted: string | null;
    /**
     * true when an online unit opens in a new window
     */
    isLaunchedInWindow: boolean;
    /**
     * the sessions a classroom unit requires
     */
    requiredSessions: number;
    /**
     * the sessions of a classroom unit
     */
    sessions: LMSMySessionI[];
    /**
     * the documents of a self-study unit
     */
    documents: {id: string, name: string, isConfirmed: boolean}[];
    /**
     * the submitted assessment attempts
     */
    attempts: number;
}

/**
 * the next step of an enrollment in the learning of the current user
 */
export interface LMSMyActionI {
    /**
     * what to do
     */
    type: Exclude<LMSUnitActionT, null>;
    /**
     * the unit progress of the step
     */
    progressId: string | null;
    /**
     * the course unit of the step
     */
    unitId: string | null;
    /**
     * the session of a check-in
     */
    sessionId: string | null;
}

/**
 * an open enrollment in the learning of the current user
 */
export interface LMSMyEnrollmentI {
    /**
     * the id of the enrollment
     */
    id: string;
    /**
     * the name of the course
     */
    courseName: string;
    /**
     * the running number of the enrollment
     */
    enrollmentNo: number;
    /**
     * the status of the enrollment: requested, invited, enrolled, in_progress or completed
     */
    status: string;
    /**
     * when the enrollment was completed, null while not
     */
    dateCompleted: string | null;
    /**
     * the due date, null when none
     */
    dateDue: string | null;
    /**
     * true when the due date has passed
     */
    isOverdue: boolean;
    /**
     * the units in sequence
     */
    units: LMSMyUnitI[];
    /**
     * the unit progress the participant works on now
     */
    currentProgressId: string | null;
    /**
     * the booked session of today whose check-in is open, with its unit and its place
     */
    todaySession: (LMSMySessionI & {unitName: string, unitSequence: number, number: number, count: number, canCheckIn: boolean}) | null;
    /**
     * the next step, null when there is none
     */
    action: LMSMyActionI | null;
}

/**
 * a skill of the current user
 */
export interface LMSMySkillI {
    /**
     * the name, a label of the skill tree
     */
    name: string;
    /**
     * the level
     */
    level: string;
    /**
     * the place of the level among the levels, 1 the lowest
     */
    levelNumber: number;
    /**
     * the expiry, null when none
     */
    validUntil: string | null;
}

/**
 * the learning of the current user
 */
export interface LMSMyTrainingsI {
    /**
     * the open enrollments
     */
    enrollments: LMSMyEnrollmentI[];
    /**
     * the skills
     */
    skills: LMSMySkillI[];
    /**
     * the courses the employee can enroll in, request, accept an invitation for or has requested
     */
    available: LMSAvailableCourseI[];
}

/**
 * what an employee can do in a course offered for enrollment: enroll, request it, accept the invitation, or wait for the approval of the request
 */
export type LMSAvailableCourseStateT = 'enroll' | 'request' | 'accept' | 'requested';

/**
 * a published course offered to the employee for enrollment
 */
export interface LMSAvailableCourseI {
    /**
     * the id of the course
     */
    courseId: string;
    /**
     * the name of the course
     */
    name: string;
    /**
     * the description of the course
     */
    description: string;
    /**
     * how participants are enrolled: open, approval or invitation
     */
    enrollmentType: string;
    /**
     * what the employee can do in the course
     */
    state: LMSAvailableCourseStateT;
}

/**
 * the result of the enrollment of the employee in a course by themself
 */
export interface LMSSelfEnrollmentResultI {
    /**
     * the id of the enrollment
     */
    enrollmentId: string;
    /**
     * enrolled, or requested for a course with approval
     */
    status: string;
}

/**
 * a session offered for booking, as chip or table row
 */
export interface LMSBookableSessionI {
    /**
     * the id of the session
     */
    id: string;
    /**
     * the day and time, e.g. Di 17.11. 14:00
     */
    label: string;
    /**
     * the date of the session in the format of the user
     */
    date: string;
    /**
     * the time span, e.g. 08:00 – 09:30
     */
    time: string;
    /**
     * the location
     */
    location: string;
    /**
     * the trainer
     */
    trainer: string;
    /**
     * the free seats or full
     */
    seatsLabel: string;
    /**
     * the booked seats against the capacity, e.g. 3 / 10 belegt
     */
    occupancyLabel: string;
    /**
     * the booked share in percent
     */
    occupancy: number;
    /**
     * true when the enrollment holds a seat
     */
    isBooked: boolean;
    /**
     * true when the session can be booked
     */
    isBookable: boolean;
    /**
     * true when every seat is taken
     */
    isFull: boolean;
}

/**
 * an open enrollment as a row of the dashlet and the header of the participant view
 */
export interface LMSTrainingRowI {
    /**
     * the enrollment
     */
    enrollment: LMSMyEnrollmentI;
    /**
     * the initials of the course
     */
    initials: string;
    /**
     * the colour of the course avatar
     */
    color: string;
    /**
     * the badge next to the course: today's session, overdue, due date or delivery
     */
    badge: string;
    /**
     * the colour theme of the badge
     */
    badgeTheme: 'info' | 'error' | 'warning' | 'neutral';
    /**
     * what the participant works on, e.g. Einheit 2 · Praxistraining · Termin 3 von 4
     */
    line: string;
    /**
     * the progress of the current unit or of the course in percent
     */
    percent: number;
    /**
     * the progress as text, e.g. 2 / 4 Termine
     */
    progressLabel: string;
    /**
     * the label of the step button, empty without a step
     */
    actionLabel: string;
    /**
     * true for the check-in, shown as brand button
     */
    isUrgent: boolean;
    /**
     * the sessions to choose from when the step is a booking
     */
    sessions: LMSBookableSessionI[];
}

/**
 * a unit as card of the participant view
 */
export interface LMSMyUnitCardI {
    /**
     * the unit
     */
    unit: LMSMyUnitI;
    /**
     * done, current or todo
     */
    state: LMSProgressStepI['state'];
    /**
     * what the unit stands at, e.g. 2 von 4 Terminen besucht
     */
    detail: string;
    /**
     * the translated delivery of the unit
     */
    deliveryLabel: string;
    /**
     * the colour of the delivery
     */
    deliveryColor: string;
    /**
     * the label of the next step when the unit is the one to work on next, e.g. Starten, empty otherwise
     */
    actionLabel: string;
}

/**
 * a skill of the current user as row of the skills dashlet
 */
export interface LMSMySkillRowI {
    /**
     * the translated name
     */
    name: string;
    /**
     * the level as L1 to L4
     */
    levelShort: string;
    /**
     * the translated level
     */
    levelLabel: string;
    /**
     * the expiry text: until, expires soon or expired; empty without expiry
     */
    expiryLabel: string;
    /**
     * the colour theme of the expiry
     */
    expiryTheme: 'neutral' | 'warning' | 'error';
}

/**
 * the texts of the booked session of today in the participant view
 */
export interface LMSTodaySessionViewI {
    /**
     * the day of the month
     */
    day: string;
    /**
     * the short month
     */
    month: string;
    /**
     * e.g. Heute · Einheit 2 · Termin 3 von 4
     */
    heading: string;
    /**
     * the unit, the time and the location
     */
    title: string;
    /**
     * the trainer and when the check-in opens
     */
    details: string;
}

/**
 * the header texts of the participant view
 */
export interface LMSMyLearningHeaderI {
    /**
     * overdue since the due date, empty when not overdue
     */
    overdue: string;
    /**
     * the number of the enrollment
     */
    enrollment: string;
    /**
     * the name of the participant
     */
    person: string;
}

/**
 * a unit of the course an AI assessment can ask about, as the backend returns it with its readable content
 */
export interface LMSAssessmentSourceUnitI {
    /**
     * the id of the unit
     */
    id: string;
    /**
     * the name of the unit
     */
    name: string;
    /**
     * the delivery of the unit
     */
    delivery: string;
    /**
     * the Moodle course read for an online unit, null when there is none or Moodle is not configured
     */
    moodleCourseId: number | null;
    /**
     * the names of the documents and materials with a released PDF
     */
    documents: string[];
    /**
     * true when the unit has content an assessment can read
     */
    isReadable: boolean;
}

/**
 * a row of the source table of an AI assessment
 */
export interface LMSAssessmentSourceI {
    /**
     * the id of the unit
     */
    id: string;
    /**
     * the name of the unit
     */
    name: string;
    /**
     * the delivery of the unit as text
     */
    delivery: string;
    /**
     * the colour of the delivery
     */
    deliveryColor: string;
    /**
     * the readable content as text, empty when there is none
     */
    content: string;
    /**
     * true when the unit has content an assessment can read and can be selected
     */
    isReadable: boolean;
    /**
     * true when the assessment asks about the unit
     */
    isSelected: boolean;
}

/**
 * an AI agent that can write the questions of an assessment
 */
export interface LMSAssessmentAgentI {
    /**
     * the name of the prompt, which the unit keeps
     */
    name: string;
    /**
     * what the prompt does
     */
    description: string;
}

/**
 * a material of a unit: a document from Document Management, kept as unit document
 */
export interface LMSUnitMaterialI {
    /**
     * the id of the unit document, empty for a material not yet saved
     */
    id?: string;
    /**
     * the id of the document
     */
    document_id: string;
    /**
     * the name of the document
     */
    document_name: string;
}

/**
 * a record selected in the module lookup
 */
export interface LMSLookupRecordI {
    /**
     * the id of the record
     */
    id: string;
    /**
     * the name of the record
     */
    name?: string;
    /**
     * the summary of the record
     */
    summary_text?: string;
}

/**
 * the content an author selected in an LTI tool
 */
export interface LMSLTIContentI {
    /**
     * the title of the content
     */
    title: string;
    /**
     * the launch url of the content, empty when the tool names none
     */
    url: string;
    /**
     * the custom parameters the launch of the content carries
     */
    custom: Record<string, string>;
    /**
     * the Moodle course the content stands for, null when it is none or not found
     */
    moodleCourseId: number | null;
}

/**
 * the state of a content selection as the backend returns it
 */
export interface LMSLTISelectionI extends Partial<LMSLTIContentI> {
    /**
     * pending while the tool is open, then selected or cancelled
     */
    status: 'pending' | 'selected' | 'cancelled';
}

/**
 * the questionnaire attempt the backend starts: the skill assessment and the questionnaire to fill in
 */
export interface LMSQuestionnaireAttemptI {
    /**
     * the skill assessment, the parent of the questionnaire participation
     */
    skillAssessmentId: string;
    /**
     * the questionnaire of the unit
     */
    questionnaireId: string;
}

/**
 * the result of a questionnaire attempt
 */
export interface LMSQuestionnaireResultI {
    /**
     * the points of the chosen options
     */
    points: number;
    /**
     * the points needed to pass
     */
    passScore: number;
    /**
     * true when the unit is completed
     */
    passed: boolean;
}

/**
 * the inputs and the save event of the fill-out modal of the questionnaires, which is opened by name
 */
export interface LMSQuestionnaireFillOutI {
    /**
     * the questionnaire to fill in
     */
    questionnaireId: string;
    /**
     * the module of the parent of the participation
     */
    parentType: string;
    /**
     * the parent of the participation
     */
    parentId: string;
    /**
     * emits after saving, true when the questionnaire was completed
     */
    saved$: Observable<boolean>;
}

/**
 * the results of an assessment step of a course as the backend returns them
 */
export interface LMSAssessmentStepResultI {
    /**
     * the id of the unit
     */
    id: string;
    /**
     * the name of the unit
     */
    name: string;
    /**
     * skill_assessment or questionnaire
     */
    delivery: string;
    /**
     * submitted attempts passed
     */
    passed: number;
    /**
     * attempts failed
     */
    failed: number;
    /**
     * participants with at least one attempt
     */
    participants: number;
    /**
     * attempts per participant
     */
    averageAttempts: number;
}

/**
 * an assessment step as the results panel shows it: its bar segments in percent and its texts
 */
export interface LMSAssessmentStepViewI extends LMSAssessmentStepResultI {
    /**
     * the delivery as text
     */
    deliveryLabel: string;
    /**
     * the colour of the delivery
     */
    deliveryColor: string;
    /**
     * the share of the passed attempts in percent
     */
    passedPercent: number;
    /**
     * the share of the failed attempts in percent
     */
    failedPercent: number;
    /**
     * the average attempts per participant as text
     */
    averageLabel: string;
}

/**
 * a unit of a course the sessions can be filtered by
 */
export interface LMSSessionUnitOptionI {
    id: string;
    name: string;
}

/**
 * the unit and the status of a session of a course, what the sessions can be filtered by
 */
export interface LMSSessionFilterValuesI {
    lmscourseunit_id: string;
    lmscourseunit_name: string;
    status: string;
}

/**
 * a document of a self-study unit: a document from Document Management the participant confirms as read, kept as unit document
 */
export interface LMSSelfStudyDocumentI {
    /**
     * the id of the unit document, empty for a document not yet saved
     */
    id?: string;
    /**
     * the id of the document
     */
    document_id: string;
    /**
     * the name of the document
     */
    document_name: string;
    /**
     * the file type from the extension of the file name, e.g. PDF
     */
    file_type?: string;
    /**
     * the names of the folders of the document from the top folder down
     */
    folder_path?: string[];
}

/**
 * a row of the documents table of a self-study unit, prepared for the display
 */
export interface LMSSelfStudyDocumentRowI {
    /**
     * the document of the row
     */
    document: LMSSelfStudyDocumentI;
    /**
     * the folders of the document joined to one path
     */
    folderPath: string;
}

/**
 * a document record loaded from Document Management for a document added to a self-study unit
 */
export interface LMSDocumentRecordI {
    /**
     * the id of the document
     */
    id: string;
    /**
     * the name of the document
     */
    name?: string;
    /**
     * the name of the file of the document
     */
    file_name?: string;
}

/**
 * the configuration of the assessment results
 */
export interface LMSAssessmentStatsConfigI {
    /**
     * true to show the results of the unit the component is shown on instead of all assessment units of the course
     */
    unitonly?: boolean;
}

/**
 * a document revision handed to the confirmation dialog of Document Management
 */
export interface LMSDocumentConfirmItemI {
    /**
     * the id of the revision
     */
    revisionId: string;
    /**
     * the name of the document
     */
    name: string;
    /**
     * the revision number
     */
    revision?: string;
    /**
     * when the participant already confirmed the revision, UTC; empty when not yet
     */
    confirmedAt?: string | null;
}

/**
 * the confirmation dialog of Document Management, opened by name since it lives outside the LMS module
 */
export interface LMSDocumentConfirmModalI {
    /**
     * the revisions to confirm
     */
    revisions: LMSDocumentConfirmItemI[];
    /**
     * true when the revisions are confirmed in their order
     */
    isSequential: boolean;
    /**
     * emits on close true when every revision is confirmed
     */
    response: OutputRef<boolean>;
}

/**
 * the tab of the courses of the participant: active and pending, completed, or open for enrollment
 */
export type LMSMyCoursesTabT = 'active' | 'completed' | 'available';

/**
 * the launch state of a unit progress: started once the tool requested the authentication of the launch, which clears the launch token
 */
export interface LMSUnitProgressLaunchStateI {
    /**
     * the time the tool first requested the authentication of a launch
     */
    date_started?: string;
    /**
     * the hash of the login hint of a launch the tool has not requested the authentication for yet
     */
    ltilaunchtoken?: string;
}

/**
 * the main and the sub fieldset a row of the courses of the participant renders for its record
 */
export interface LMSRowFieldsetsI {
    /**
     * the fieldset of the first line
     */
    fieldset?: string;
    /**
     * the fieldset of the second line
     */
    subfieldset?: string;
}

/**
 * a record handed to the model provider of a row, so the fieldsets of the row render it
 */
export interface LMSRowModelProviderI {
    /**
     * the module of the record
     */
    module: string;
    /**
     * the id of the record
     */
    id: string;
    /**
     * the data of the record
     */
    data: Record<string, unknown>;
}

/**
 * a figure of the learning dashlet: a count with its label and the tab of Mein Lernen it opens
 */
export interface LMSLearningFigureI {
    /**
     * the label of the figure
     */
    label: string;
    /**
     * the number of trainings, invitations or courses
     */
    count: number;
    /**
     * the tab of Mein Lernen the figure opens
     */
    tab: LMSMyCoursesTabT;
}
