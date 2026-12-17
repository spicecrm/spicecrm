/**
 * @module ModuleLMS
 */
import {Component, computed, Signal} from '@angular/core';
import {toSignal} from '@angular/core/rxjs-interop';
import {fieldGeneric} from '../../../objectfields/components/fieldgeneric';
import {LMSRecordT} from '../interfaces/lms.interfaces';

/**
 * shows the booked seats of a session against its capacity, e.g. 3 / 10 booked
 */
@Component({
    selector: 'field-lms-session-seats',
    templateUrl: '../templates/fieldlmssessionseats.html',
    standalone: false
})
export class fieldLMSSessionSeats extends fieldGeneric {

    /**
     * the data of the session, so the seats follow its bookings
     */
    private sessionData: Signal<LMSRecordT> = toSignal(this.model.data$);

    /**
     * the booked seats and the capacity as text
     */
    public seats: Signal<string> = computed(() => {
        const session = this.sessionData() ?? {};
        return this.language.getLabelFormatted('LBL_LMS_SEATS_BOOKED', [Number(session.booked) || 0, Number(session.capacity) || 0]);
    });
}
