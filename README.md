# X-Debuger 🐛

A comprehensive Laravel debugging skill with Xdebug integration through a custom MCP server for Claude Code.

[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](https://opensource.org/licenses/MIT)
[![Claude Code Skill](https://img.shields.io/badge/Claude_Code-Skill-blue)](https://skills.sh)

## Features

- **Breakpoint Management** - Add, remove, list, and toggle breakpoints programmatically
- **Step-by-Stepping Control** - Step into, over, out; continue execution
- **Variable Inspection** - Inspect locals, globals; evaluate expressions with Laravel-specific formatting
- **dd() Capture & Analysis** - Non-blocking dump capture and AI-powered analysis

## Installation

### Via skills.sh (Recommended)

```bash
npx skills add MamounHisham1/x-debuger
```

### Manual Installation

The plugin can be installed globally or per-project.

### Quick Start

1. **Install Xdebug:**
   ```bash
   ~/.claude/plugins/laravel-debugging/skills/laravel-debugging/scripts/install-xdebug.sh
   ```

2. **Test Xdebug connection:**
   ```bash
   ~/.claude/plugins/laravel-debugging/skills/laravel-debugging/scripts/test-connection.php
   ```

3. **Set up VS Code in your Laravel project:**
   ```bash
   cd /path/to/your/laravel/project
   ~/.claude/plugins/laravel-debugging/skills/laravel-debugging/scripts/setup-vscode.sh
   ```

## Usage

The skill activates automatically when you mention:
- "debug", "breakpoint", "step through"
- "inspect variables", "dd()", "Xdebug"
- "debugging routes", "controllers", "queues"

### Examples

```
Debug why deal creation fails
Set breakpoint at DealController.php line 88
Show me the local variables
Step over to the next line
Analyze the most recent dd() output
```

## Plugin Structure

```
~/.claude/plugins/laravel-debugging/
├── plugin.json                    # Plugin manifest
├── .mcp.json                      # MCP server configuration
├── servers/xdebug-mcp-server/     # Xdebug MCP server
│   ├── src/
│   │   ├── DbgpClient.php         # DBGp protocol client
│   │   ├── ConnectionManager.php  # Session state management
│   │   ├── LaravelVariableFormatter.php  # Eloquent/Collection formatting
│   │   ├── server.php             # MCP server entry point
│   │   └── tools/                 # MCP tools
│   │       ├── BreakpointManage.php
│   │       ├── StepControl.php
│   │       ├── VariableInspect.php
│   │       └── DumpCapture.php
│   └── package.json
├── skills/laravel-debugging/      # Skill documentation
│   ├── SKILL.md                   # Core skill instructions
│   ├── references/                # Detailed guides
│   ├── examples/                  # Debugging scenarios
│   └── scripts/                   # Setup and test scripts
└── templates/                     # VS Code templates
    ├── launch.json.template
    └── php.ini.template
```

## MCP Tools

The plugin exposes these MCP tools:

### BreakpointManage
- `add_breakpoint(file, line, condition?)` - Set breakpoint
- `remove_breakpoint(breakpoint_id)` - Remove breakpoint
- `list_breakpoints()` - List all breakpoints
- `toggle_breakpoint(breakpoint_id, enabled)` - Enable/disable breakpoint

### StepControl
- `step_into()` - Step into function calls
- `step_over()` - Step to next line
- `step_out()` - Step out of function
- `continue_execution()` - Continue until breakpoint
- `stop_debugging()` - Stop debugging session

### VariableInspect
- `get_locals(depth?)` - Get local variables
- `get_globals()` - Get global variables
- `evaluate_expression(expression)` - Evaluate PHP code
- `watch_variable(variable_name)` - Watch variable

### DumpCapture
- `capture_last_dump()` - Get most recent dd() output
- `get_dump_history()` - Get all captured dumps
- `analyze_dump(dump_id?)` - Analyze dump with AI

## Requirements

- PHP 8.2+
- Xdebug 3.x
- Laravel 10+ or 11+
- VS Code with PHP Debug extension

## Troubleshooting

### Xdebug Not Connecting

```bash
# Check if Xdebug is loaded
php -v | grep Xdebug

# Verify configuration
php -i | grep xdebug

# Check port
netstat -an | grep 9003
```

### MCP Server Not Starting

```bash
# Check PHP version
php -v

# Verify required extensions
php -m | grep -E "xml|sockets"

# Check server logs
~/.claude/plugins/laravel-debugging/servers/xdebug-mcp-server/src/server.php
```

### Breakpoints Not Hitting

- Verify pathMappings in VS Code launch.json
- Check that code is being executed
- Clear opcache: `php artisan opcache:clear`

## Documentation

- `SKILL.md` - Core debugging instructions
- `references/xdebug-setup.md` - Xdebug installation guide
- `references/dbgp-protocol.md` - DBGp protocol reference
- `references/laravel-debugging-patterns.md` - Laravel-specific patterns
- `references/vscode-integration.md` - VS Code setup guide
- `examples/` - Real-world debugging scenarios

## License

MIT

## Credits

Built with [Claude Code](https://claude.com/claude-code) and inspired by:
- Laravel Boost MCP server
- Xdebug DBGp protocol
- VS Code PHP Debug extension

## Repository

GitHub: [https://github.com/MamounHisham1/X-Debuger](https://github.com/MamounHisham1/X-Debuger)

## License

MIT © [MamounHisham1](https://github.com/MamounHisham1)
