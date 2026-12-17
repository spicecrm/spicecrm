/**
 * @module services
 */
import {Injectable} from '@angular/core';
import {ProofOfWorkChallengeI} from './interfaces.service';

/**
 * solves the proof of work challenges of the backend bot protection in the browser
 */
@Injectable({
    providedIn: 'root'
})
export class ProofOfWorkService {

    /**
     * number of hashes computed in parallel per round, keeps the page responsive between rounds
     */
    private static readonly BATCH_SIZE = 256;

    /**
     * encodes the text that is hashed
     */
    private encoder = new TextEncoder();

    /**
     * finds the nonce whose SHA-256 hash with the salt of the challenge starts with the required number of zero bits
     * @param challenge
     */
    public async solve(challenge: ProofOfWorkChallengeI): Promise<string> {
        for (let start = 0; ; start += ProofOfWorkService.BATCH_SIZE) {
            const nonces = Array.from({length: ProofOfWorkService.BATCH_SIZE}, (_, index) => String(start + index));
            const hashes = await Promise.all(nonces.map(nonce => crypto.subtle.digest('SHA-256', this.encoder.encode(challenge.salt + nonce))));
            const solvedIndex = hashes.findIndex(hash => this.countLeadingZeroBits(new Uint8Array(hash)) >= challenge.difficulty);

            if (solvedIndex >= 0) return nonces[solvedIndex];
        }
    }

    /**
     * the number of leading zero bits of a hash
     * @param bytes
     */
    private countLeadingZeroBits(bytes: Uint8Array): number {
        let bits = 0;

        for (const byte of bytes) {
            if (byte === 0) {
                bits += 8;
                continue;
            }
            return bits + Math.clz32(byte) - 24;
        }

        return bits;
    }
}
