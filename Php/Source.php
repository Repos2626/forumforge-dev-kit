<?php

namespace ForumForge\DevKit\Php;

/**
 * Reads a PHP file without running it: its class, parent, description and methods.
 */
class Source
{
	public $tokens = [];
	public $code = '';
	public $namespace = '';
	public $class = '';
	public $type = '';
	public $abstract = false;
	public $parent = '';
	public $doc = '';
	public $line = 0;
	/** short name => full name */
	public $uses = [];
	/** full class name => line */
	public $useLines = [];
	/** name => [visibility, static, line, params, required, variadic, signature, doc, callsParent, body start and end token] */
	public $methods = [];

	/** @param string $name class to look for when a file has more than one, without its namespace */
	public function __construct(string $code, string $name = '')
	{
		$this->code = $code;
		$this->tokens = @token_get_all($code);
		$this->read($name);
		if ($name !== '' && $this->class === '')
		{
			$this->uses = $this->useLines = $this->methods = [];
			$this->read('');
		}
	}

	public static function fromFile(string $file): self
	{
		return new self((string) file_get_contents($file), basename($file, '.php'));
	}

	protected static function id($token)
	{
		return is_array($token) ? $token[0] : $token;
	}

	protected static function text($token): string
	{
		return is_array($token) ? $token[1] : $token;
	}

	/** Index of the next token that isn't white space or a comment. */
	public function next(int $i): int
	{
		do
		{
			$i++;
		}
		while (isset($this->tokens[$i]) && in_array(self::id($this->tokens[$i]), [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true));
		return $i;
	}

	public function previous(int $i): int
	{
		do
		{
			$i--;
		}
		while ($i >= 0 && in_array(self::id($this->tokens[$i]), [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true));
		return $i;
	}

	public function resolve(string $name): string
	{
		if ($name === '' || $name[0] === '\\')
		{
			return ltrim($name, '\\');
		}
		$parts = explode('\\', $name, 2);
		$alias = strtolower($parts[0]);
		if (isset($this->uses[$alias]))
		{
			return $this->uses[$alias] . (isset($parts[1]) ? '\\' . $parts[1] : '');
		}
		return ($this->namespace !== '' ? $this->namespace . '\\' : '') . $name;
	}

	protected function read(string $name): void
	{
		$t = $this->tokens;
		$count = count($t);
		$depth = 0;
		$classDepth = null;
		$doc = '';
		$flags = [];
		$enum = defined('T_ENUM') ? constant('T_ENUM') : -1;

		for ($i = 0; $i < $count; $i++)
		{
			$id = self::id($t[$i]);
			if ($id === T_WHITESPACE || $id === T_COMMENT)
			{
				continue;
			}
			if ($id === T_DOC_COMMENT)
			{
				$doc = $t[$i][1];
				continue;
			}

			if ($id === '{' || $id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES)
			{
				$depth++;
			}
			else if ($id === '}')
			{
				$depth--;
				if ($classDepth !== null && $depth < $classDepth)
				{
					$classDepth = null;
				}
			}
			else if ($id === T_NAMESPACE && $depth === 0)
			{
				$n = $this->next($i);
				$this->namespace = self::text($t[$n] ?? '');
			}
			else if ($id === T_USE && $classDepth === null)
			{
				$line = $t[$i][2];
				$text = '';
				for ($j = $i + 1; $j < $count && $t[$j] !== ';' && $t[$j] !== '('; $j++)
				{
					$text .= self::text($t[$j]);
				}
				if (($t[$j] ?? '') === ';')
				{
					$this->addUse(trim($text), $line);
					$i = $j;
				}
			}
			else if (in_array($id, [T_CLASS, T_INTERFACE, T_TRAIT, $enum], true) && $this->class === '')
			{
				$n = $this->next($i);
				if (self::id($t[$n] ?? '') !== T_STRING || self::id($t[$this->previous($i)] ?? '') === T_DOUBLE_COLON
					|| $name !== '' && strcasecmp($t[$n][1], $name) !== 0)
				{
					continue;
				}
				$this->class = ($this->namespace !== '' ? $this->namespace . '\\' : '') . $t[$n][1];
				$this->type = strtolower($t[$i][1]);
				$this->abstract = in_array(T_ABSTRACT, $flags, true);
				$this->line = $t[$i][2];
				$this->doc = self::cleanDoc($doc);
				for ($j = $n; $j < $count && $t[$j] !== '{'; $j++)
				{
					if (self::id($t[$j]) === T_EXTENDS && $this->type === 'class')
					{
						$this->parent = $this->resolve(self::text($t[$this->next($j)]));
					}
				}
				$i = $j;
				$depth++;
				$classDepth = $depth;
				$doc = '';
			}
			else if ($id === T_FUNCTION && $classDepth !== null && $depth === $classDepth)
			{
				$i = $this->readMethod($i, $flags, $doc);
				$doc = '';
			}

			if (in_array($id, [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_ABSTRACT, T_FINAL], true))
			{
				$flags[] = $id;
			}
			else
			{
				$flags = [];
				if ($id === ';' || $id === '}')
				{
					$doc = '';
				}
			}
		}
	}

	protected function addUse(string $text, int $line): void
	{
		if (preg_match('/^(function|const)\s/i', $text))
		{
			return;
		}
		$prefix = '';
		if (preg_match('/^(.*?)\\\\\{(.*)\}$/s', $text, $m))
		{
			$prefix = trim($m[1]) . '\\';
			$text = $m[2];
		}
		foreach (explode(',', $text) AS $part)
		{
			$part = trim($part);
			if ($part === '')
			{
				continue;
			}
			$bits = preg_split('/\s+as\s+/i', $part);
			$full = ltrim($prefix . $bits[0], '\\');
			$alias = $bits[1] ?? substr(strrchr('\\' . $full, '\\'), 1);
			$this->uses[strtolower($alias)] = $full;
			$this->useLines[$full] = $line;
		}
	}

	protected function readMethod(int $i, array $flags, string $doc): int
	{
		$t = $this->tokens;
		$count = count($t);
		$line = $t[$i][2];
		$n = $this->next($i);
		if (self::text($t[$n]) === '&' || self::id($t[$n]) !== T_STRING && trim(self::text($t[$n])) === '&')
		{
			$n = $this->next($n);
		}
		$name = self::text($t[$n]);

		// parameters
		$open = $this->next($n);
		$level = 0;
		$text = '';
		$params = $required = 0;
		$variadic = $hasDefault = $inParam = false;
		$finish = function () use (&$params, &$required, &$hasDefault, &$inParam, &$variadic)
		{
			if ($inParam)
			{
				$params++;
				if (!$hasDefault && !$variadic)
				{
					$required = $params;
				}
			}
			$hasDefault = $inParam = false;
		};
		for ($j = $open; $j < $count; $j++)
		{
			$id = self::id($t[$j]);
			$text .= $id === T_WHITESPACE ? ' ' : ($id === T_COMMENT || $id === T_DOC_COMMENT ? '' : self::text($t[$j]));
			if ($id === '(' || $id === '[')
			{
				$level++;
			}
			else if ($id === ')' || $id === ']')
			{
				$level--;
				if (!$level)
				{
					$finish();
					break;
				}
			}
			else if ($level === 1)
			{
				if ($id === ',')
				{
					$finish();
				}
				else if ($id === T_VARIABLE)
				{
					$inParam = true;
				}
				else if ($id === '=')
				{
					$hasDefault = true;
				}
				else if ($id === T_ELLIPSIS)
				{
					$variadic = true;
				}
			}
		}

		// body
		$start = $j;
		while (isset($t[$start]) && $t[$start] !== '{' && $t[$start] !== ';')
		{
			$start++;
		}
		$end = $start;
		$callsParent = false;
		if (($t[$start] ?? '') === '{')
		{
			$level = 0;
			for ($end = $start; $end < $count; $end++)
			{
				$id = self::id($t[$end]);
				if ($id === '{' || $id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES)
				{
					$level++;
				}
				else if ($id === '}' && !--$level)
				{
					break;
				}
				else if ($id === T_STRING && strtolower($t[$end][1]) === 'parent')
				{
					$p = $this->next($end);
					$m = $this->next($p);
					if (self::id($t[$p] ?? '') === T_DOUBLE_COLON && strcasecmp(self::text($t[$m] ?? ''), $name) === 0)
					{
						$callsParent = true;
					}
				}
			}
		}

		$this->methods[$name] = [
			'visibility' => in_array(T_PRIVATE, $flags, true) ? 'private' : (in_array(T_PROTECTED, $flags, true) ? 'protected' : 'public'),
			'static' => in_array(T_STATIC, $flags, true),
			'line' => $line,
			'params' => $params,
			'required' => $required,
			'variadic' => $variadic,
			'signature' => $name . preg_replace('/\s+/', ' ', $text),
			'doc' => self::cleanDoc($doc),
			'callsParent' => $callsParent,
			'start' => $start,
			'end' => $end,
		];
		return $end;
	}

	/** Source text of a method's body. */
	public function body(string $method): string
	{
		$info = $this->methods[$method] ?? null;
		if (!$info)
		{
			return '';
		}
		$text = '';
		for ($i = $info['start']; $i <= $info['end']; $i++)
		{
			$id = self::id($this->tokens[$i] ?? '');
			$text .= $id === T_COMMENT || $id === T_DOC_COMMENT ? '' : self::text($this->tokens[$i] ?? '');
		}
		return $text;
	}

	/** First paragraph of a doc comment, without the tags. */
	public static function cleanDoc(string $doc): string
	{
		$lines = [];
		foreach (preg_split('/\R/', $doc) AS $line)
		{
			$line = trim(preg_replace('#^\s*/?\*+/?|\*/\s*$#', '', $line));
			if ($line === '' && $lines || $line !== '' && $line[0] === '@')
			{
				break;
			}
			if ($line !== '')
			{
				$lines[] = $line;
			}
		}
		$text = implode(' ', $lines);
		return $text === 'COLUMNS' || $text === 'GETTERS' || $text === 'RELATIONS' ? '' : $text; // headings in XenForo's entities
	}
}
