/**
 * @module services
 */
import {Injectable} from '@angular/core';

type TokenType =
    | 'number' | 'identifier' | '(' | ')' | ',' | '(end)'
    | '+' | '-' | '*' | '/' | '%' | '^' | '=';

interface Token {
    type: TokenType | string;
    value?: number | string;
}

interface NumberNode { type: 'number'; value: number; }
interface IdentifierNode { type: 'identifier'; value: string; }
interface BinaryNode { type: '+' | '-' | '*' | '/' | '%' | '^'; left: ASTNode; right: ASTNode; }
interface UnaryNode { type: '-'; right: ASTNode; }
interface AssignNode { type: 'assign'; name: string; value: ASTNode; }
interface CallNode { type: 'call'; name: string; args: ASTNode[]; }
interface FunctionNode { type: 'function'; name: string; args: IdentifierNode[]; value: ASTNode; }

type ASTNode = NumberNode | IdentifierNode | BinaryNode | UnaryNode | AssignNode | CallNode | FunctionNode;

/**
 * a service which provides a compiler to evaluate mathematical expressions
 */
@Injectable({
    providedIn: 'root'
})
export class MathExpressionCompilerService {

    /**
     * parse and evaluate a mathematical expression, optionally with named variables
     * @param input  expression string, e.g. "2 * (x + 1)"
     * @param vars   optional variable map, e.g. { x: 5 }
     * @returns evaluated numeric result
     */
    public do(input: string, vars: Record<string, number> = {}): number {
        const result = this.evaluate(this.parse(this.lex(input)), vars);
        return typeof result === 'number' ? result : parseFloat(result);
    }

    /** tokenize the input string into a flat token list */
    public lex(input: string): Token[] {
        const isOperator   = (c: string) => /[+\-*/^%=(),]/.test(c);
        const isDigit      = (c: string) => /[0-9]/.test(c);
        const isWhiteSpace = (c: string) => /\s/.test(c);
        const isIdentifier = (c: string) =>
            typeof c === 'string' && !isOperator(c) && !isDigit(c) && !isWhiteSpace(c);

        const tokens: Token[] = [];
        let i = 0;

        const peek    = () => input[i];
        const advance = () => input[++i];
        const addToken = (type: string, value?: number | string) => tokens.push({type, value});

        while (i < input.length) {
            const c = peek();
            if (isWhiteSpace(c)) {
                advance();
            } else if (isOperator(c)) {
                addToken(c);
                advance();
            } else if (isDigit(c)) {
                let num = '';
                let ch = c;
                do { num += ch; ch = advance(); } while (isDigit(ch));
                if (ch === '.') {
                    do { num += ch; ch = advance(); } while (isDigit(ch));
                }
                const parsed = parseFloat(num);
                if (!isFinite(parsed)) throw new Error('Number is too large or too small for a 64-bit double.');
                addToken('number', parsed);
            } else if (isIdentifier(c)) {
                let idn = '';
                let ch = c;
                do { idn += ch; ch = advance(); } while (isIdentifier(ch));
                addToken('identifier', idn);
            } else {
                throw new Error(`Unrecognized token: '${c}' at position ${i}`);
            }
        }
        addToken('(end)');
        return tokens;
    }

    /** build a parse tree from the token list */
    public parse(tokens: Token[]): ASTNode[] {
        type SymbolDef = { lbp?: number; nud?: (t: any) => ASTNode; led?: (left: ASTNode) => ASTNode; };
        const symbols: Record<string, SymbolDef> = {};

        const symbol = (id: string, nud?: SymbolDef['nud'], lbp?: number, led?: SymbolDef['led']) => {
            const sym = symbols[id] ?? {};
            symbols[id] = {lbp: sym.lbp ?? lbp, nud: sym.nud ?? nud, led: sym.led ?? led};
        };

        let i = 0;
        const token     = (): any => { const t = tokens[i]; return Object.assign(Object.create(symbols[t.type] ?? {}), t); };
        const advance   = () => { i++; return token(); };
        const expression = (rbp: number): ASTNode => {
            let t = token();
            advance();
            if (!t.nud) throw new Error(`Unexpected token: ${t.type}`);
            let left: ASTNode = t.nud(t);
            while (rbp < (token().lbp ?? 0)) {
                t = token();
                advance();
                if (!t.led) throw new Error(`Unexpected token: ${t.type}`);
                left = t.led(left);
            }
            return left;
        };

        const infix = (id: string, lbp: number, rbp?: number, led?: SymbolDef['led']) => {
            rbp = rbp ?? lbp;
            symbol(id, undefined, lbp, led ?? ((left) => ({type: id, left, right: expression(rbp)} as any)));
        };
        const prefix = (id: string, rbp: number) => {
            symbol(id, () => ({type: id, right: expression(rbp)} as any));
        };

        symbol('(', () => {
            const value = expression(2);
            if (token().type !== ')') throw new Error("Expected closing parenthesis ')'");
            advance();
            return value;
        });
        symbol('number', (t) => t);
        symbol('identifier', (t) => {
            if (token().type === '(') {
                const args: ASTNode[] = [];
                if (tokens[i + 1].type === ')') advance();
                else {
                    do { advance(); args.push(expression(2)); } while (token().type === ',');
                    if (token().type !== ')') throw new Error("Expected closing parenthesis ')'");
                }
                advance();
                return {type: 'call', name: t.value, args} as CallNode;
            }
            return t as IdentifierNode;
        });

        symbol(',');
        symbol(')');
        symbol('(end)');

        prefix('-', 7);
        infix('^', 6, 5);
        infix('*', 4);
        infix('/', 4);
        infix('%', 4);
        infix('+', 3);
        infix('-', 3);
        infix('=', 1, 2, (left: any) => {
            if (left.type === 'call') {
                for (const arg of left.args) {
                    if (arg.type !== 'identifier') throw new Error('Invalid argument name');
                }
                return {type: 'function', name: left.name, args: left.args, value: expression(2)} as FunctionNode;
            } else if (left.type === 'identifier') {
                return {type: 'assign', name: left.value, value: expression(2)} as AssignNode;
            }
            throw new Error('Invalid lvalue');
        });

        const parseTree: ASTNode[] = [];
        while (token().type !== '(end)') parseTree.push(expression(0));
        return parseTree;
    }

    /** evaluate the parse tree, with optional external variable bindings */
    public evaluate(parseTree: ASTNode[], externalVars: Record<string, number> = {}): number | string {
        const operators: Record<string, (a: number, b?: number) => number> = {
            '+': (a, b) => a + b,
            '-': (a, b) => b !== undefined ? a - b : -a,
            '*': (a, b) => a * b,
            '/': (a, b) => a / b,
            '%': (a, b) => a % b,
            '^': (a, b) => Math.pow(a, b),
        };

        const variables: Record<string, number> = {
            pi: Math.PI,
            e:  Math.E,
            ...externalVars,
        };

        const functions: Record<string, (...args: number[]) => number> = {
            sin:    Math.sin,
            cos:    Math.cos,
            tan:    Math.tan,
            asin:   Math.asin,
            acos:   Math.acos,
            atan:   Math.atan,
            atan2:  Math.atan2,
            abs:    Math.abs,
            round:  Math.round,
            ceil:   Math.ceil,
            floor:  Math.floor,
            log:    Math.log,
            log2:   Math.log2,
            log10:  Math.log10,
            exp:    Math.exp,
            sqrt:   Math.sqrt,
            cbrt:   Math.cbrt,
            pow:    Math.pow,
            max:    Math.max,
            min:    Math.min,
            random: Math.random,
            sign:   Math.sign,
            trunc:  Math.trunc,
            hypot:  Math.hypot,
        };

        let args: Record<string, number> = {};

        const parseNode = (node: ASTNode): number | undefined => {
            if (node.type === 'number') return node.value;

            if (operators[node.type]) {
                const op = node as any;
                if (op.left !== undefined) return operators[node.type](parseNode(op.left), parseNode(op.right));
                return operators[node.type](parseNode(op.right));
            }

            if (node.type === 'identifier') {
                const name = (node as IdentifierNode).value;
                const value = args.hasOwnProperty(name) ? args[name] : variables[name];
                if (value === undefined) throw new Error(`'${name}' is undefined`);
                return value;
            }

            if (node.type === 'assign') {
                variables[(node as AssignNode).name] = parseNode((node as AssignNode).value);
                return undefined;
            }

            if (node.type === 'call') {
                const callNode = node as CallNode;
                const fn = functions[callNode.name];
                if (!fn) throw new Error(`Unknown function: '${callNode.name}'`);
                const evaluatedArgs = callNode.args.map(a => parseNode(a));
                return fn(...evaluatedArgs);
            }

            if (node.type === 'function') {
                const fnNode = node as FunctionNode;
                functions[fnNode.name] = (...fnArgs) => {
                    for (let k = 0; k < fnNode.args.length; k++) args[fnNode.args[k].value] = fnArgs[k];
                    const ret = parseNode(fnNode.value);
                    args = {};
                    return ret;
                };
                return undefined;
            }

            throw new Error(`Unknown node type: ${(node as any).type}`);
        };

        let output = '';
        let lastValue: number | undefined;
        for (const node of parseTree) {
            const value = parseNode(node);
            if (value !== undefined) {
                lastValue = value;
                output += value + '\n';
            }
        }

        // when only a single expression, return the number directly
        if (parseTree.length === 1 && lastValue !== undefined) return lastValue;
        return output.trim();
    }
}
