# DBGp (Debug Adapter Protocol) Reference

## Overview

DBGp is a protocol for communication between debugger engines (like Xdebug) and IDE clients. It uses XML-based messages over a TCP connection.

## Connection

### Initialization
Client connects to Xdebug (default: 127.0.0.1:9003). Xdebug sends an `<init>` message:

```xml
<init xmlns="urn:debugger_protocol_v1"
      fileuri="file:///path/to/script.php"
      language="PHP"
      appid="1234"
      idekey="VSCODE">
  <engine version="3.2.0">
    <name>Xdebug</name>
  </engine>
  <author>
    <name>Derick Rethans</name>
  </author>
  <url>https://xdebug.org</url>
  <copyright>Copyright (c) 2002-2024</copyright>
</init>
```

## Commands

### General Format

```
command_name -i transaction_id [-argument value] [-- data]
```

Null character (`\0`) terminates commands.

### Transaction IDs

Each command requires a unique transaction ID. Simple incrementing integers work well:
```
-i 0, -i 1, -i 2, ...
```

## Breakpoint Commands

### breakpoint_set

Set a breakpoint:
```
breakpoint_set -i 1 -t line -f file:///path/to/file.php -n 42
```

With condition:
```
breakpoint_set -i 2 -t line -f file:///path/to/file.php -n 42 -- $x > 10
```

Response:
```xml
<response xmlns="urn:debugger_protocol_v1"
          command="breakpoint_set"
          transaction_id="1"
          id="1234567890"
          state="enabled"/>
```

### breakpoint_list

List all breakpoints:
```
breakpoint_list -i 3
```

### breakpoint_remove

Remove a breakpoint:
```
breakpoint_remove -i 4 -d 1234567890
```

### breakpoint_update

Update breakpoint properties:
```
breakpoint_update -i 5 -d 1234567890 -s disabled
```

## Execution Control Commands

### run

Continue execution until next breakpoint:
```
run -i 6
```

### step_into

Step into function calls:
```
step_into -i 7
```

### step_over

Step over (next line):
```
step_over -i 8
```

### step_out

Step out of current function:
```
step_out -i 9
```

### stop

Stop debugging session:
```
stop -i 10
```

## Variable Inspection Commands

### context_get

Get variables in current context:
```
context_get -i 11 -d 0
```

Parameters:
- `-d depth` - Context depth (0 = current)
- `-c context` - Context ID (0 = globals, 1 = locals)

Response:
```xml
<response xmlns="urn:debugger_protocol_v1"
          command="context_get"
          transaction_id="11"
          context="0">
  <property name="$var" type="string" size="5" encoding="base64">
    aGVsbG8=
  </property>
</response>
```

### property_get

Get specific property:
```
property_get -i 12 -n $var -d 0
```

### eval

Evaluate PHP expression:
```
eval -i 13 -- $user->getName()
```

Response:
```xml
<response xmlns="urn:debugger_protocol_v1"
          command="eval"
          transaction_id="13">
  <property type="string" size="8" encoding="base64">
    Sm9obiBEb2U=
  </property>
</response>
```

## Status Commands

### status

Get current execution status:
```
status -i 14
```

Response:
```xml
<response xmlns="urn:debugger_protocol_v1"
          command="status"
          transaction_id="14"
          status="break"
          filename="file:///path/to/file.php"
          lineno="42"/>
```

Status values:
- `starting` - Debugging session starting
- `stopping` - Debugging session stopping
- `stopped` - Session stopped
- `running` - Script is running
- `break` - Paused at breakpoint

## Stack Trace Commands

### stack_get

Get current stack trace:
```
stack_get -i 15
```

Response:
```xml
<response xmlns="urn:debugger_protocol_v1"
          command="stack_get"
          transaction_id="15">
  <stack level="0"
         type="file"
         filename="file:///path/to/file.php"
         lineno="42"
         where="methodName"
         class="ClassName"/>
</response>
```

## Stream Commands

### stream_get

Read stdout/stderr stream:
```
stream_get -i 16 -c 1
```

## Error Handling

Errors are indicated in the response:
```xml
<response xmlns="urn:debugger_protocol_v1"
          command="breakpoint_set"
          transaction_id="1"
          error="5"
          reason="invalid line number"/>
```

Error codes:
- `0` - No error
- `1` - Parse error in command
- `2` - Duplicate argument in command
- `3` - Invalid or missing options
- `4` - Unimplemented command
- `5` - Command not available
- `100` - Can not start debugging session
- `200` - Invalid breakpoint ID
- `201` - Invalid breakpoint type
- `202` - Invalid breakpoint state

## Message Flow

### Typical Session

1. Client connects to Xdebug
2. Xdebug sends `<init>` message
3. Client sends `feature_set` commands if needed
4. Client sends `breakpoint_set` commands
5. Client sends `run` command
6. Xdebug runs script until breakpoint
7. Xdebug sends `<response>` with status="break"
8. Client inspects variables with `context_get`
9. Client sends `step_into` or `run`
10. Repeat from step 6 until script ends
11. Xdebug sends `<response>` with status="stopped"
12. Client closes connection

## Async Messages

Xdebug can send asynchronous messages:

### Stream Output
```xml
<stream xmlns="urn:debugger_protocol_v1"
        type="stdout"
        encoding="base64">
SGVsbG8gV29ybGQh
</stream>
```

### Status Change
```xml
<response xmlns="urn:debugger_protocol_v1"
          status="break"
          filename="file:///path/to/file.php"
          lineno="42"/>
```

## Best Practices

1. **Always include transaction IDs** - Required for command/response matching
2. **Terminate with null byte** - Commands must end with `\0`
3. **Handle timeouts** - Commands may not respond if script is running
4. **Parse XML carefully** - Use proper XML parser, not regex
5. **Check error codes** - Always check for error in response attributes
6. **Manage connection state** - Handle disconnections gracefully
7. **Use base64 encoding** - Binary data is base64-encoded in XML

## Resources

- DBGp Specification: https://xdebug.org/docs/dbgp
- Xdebug Documentation: https://xdebug.org/docs
- Example Implementations: See Xdebug source code
