<!DOCTYPE html>
<html lang="el">

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Εκτύπωση email </title>

    @php
        use ZBateson\MailMimeParser\Header\HeaderConsts;
        // R5b review: the bodies as the inbox reads them (a winmail.dat's text/HTML when the e-mail has none)
        $bodyHtml = (string) \App\Support\Mail\MailContent::html($mailMessage);
        $bodyText = (string) ($bodyText ?? $mailMessage->getTextContent());
        // Z33 (C15): an e-mail without a From or a Date header (a scanner, a monitoring device), or a From naming no
        // address (`undisclosed-recipients:;`), is kept too: these ended in a server error, and it was never registered
        $from = $mailMessage->getHeader(HeaderConsts::FROM)?->getAddresses()[0] ?? null;
        $sentAt = \App\Support\Mail\MailContent::date($mailMessage)?->setTimezone(\App\Services\Mail\EmailRegistration::zone());
    @endphp


    {{-- Z02: its own few styles (the copy is kept with the protocol and opened for years); it linked Bootstrap 3 from
         a CDN, so every opening asked an outside site. The class names stay as they were. --}}
    <style>
        body { margin: 0; font: 14px/1.43 "Helvetica Neue", Helvetica, Arial, sans-serif; color: #333; }
        .container { max-width: 1170px; margin: 0 auto; padding: 0 15px; }
        .panel { border: 1px solid #ddd; border-radius: 4px; padding: 0 15px; margin-bottom: 20px; }
        .row { display: flex; flex-wrap: wrap; margin: 0 -15px; }
        .bg-warning { background: #fcf8e3; }
        .form-control-static { padding: 7px 15px; box-sizing: border-box; min-height: 34px; overflow-wrap: anywhere; }
        .col-md-1 { width: 8.333%; } .col-md-2 { width: 16.667%; } .col-md-8 { width: 66.667%; }
        .col-md-10 { width: 83.333%; } .col-md-11 { width: 91.667%; } .col-md-12 { width: 100%; }
        @media (max-width: 767px) { [class*="col-md-"] { width: 100%; } }
        .small { font-size: 85%; }
        hr { border: 0; border-top: 1px solid #eee; margin: 20px 0; }
    </style>
</head>

<body>
    <div class="container">
        <div class="row">&nbsp;</div>
        <div class="panel panel-default col-md-12 col-sm-12  ">
            <div class="row bg-warning">
                <div class="form-control-static col-md-1 col-sm-1  "><strong>Από:</strong></div>
                <div class="form-control-static col-md-8 col-sm-8  ">
                    @if ($from)
                        {{ $from->getName() }}
                        {{ $from->getName() ? '<' . $from->getEmail() . '>' : $from->getEmail() }}
                    @endif
                </div>
                <div class="form-control-static col-md-1 col-sm-1 "><strong>Ημνία:</strong></div>
                <div class="form-control-static col-md-2 col-sm-2 ">
                    {{ $sentAt?->format('d/m/Y H:i:s') }}
                </div>
            </div>
            <div class="row bg-warning ">
                <div class="form-control-static col-md-1 col-sm-1"><strong>Θέμα:</strong></div>
                @php
                    $subject = $mailMessage->getHeaderValue(HeaderConsts::SUBJECT);
                @endphp
                <div class="form-control-static col-md-11 col-sm-11  "><strong>{{ $subject }}</strong></div>
            </div>
            @if ($mailMessage->getHeader(HeaderConsts::TO) && $mailMessage->getHeader(HeaderConsts::TO)->getRawValue())
                <div class="row bg-warning ">
                    <div class="form-control-static col-md-1 col-sm-1"><strong>Προς:</strong></div>
                    <div class="form-control-static col-md-11 col-sm-11">
                        @foreach ($mailMessage->getHeader(HeaderConsts::TO)->getAddresses() as $getTo)
                            {{ $getTo->getName() ?? null }}{{ $getTo->getName() ? '<' . $getTo->getEmail() . '>' : $getTo->getEmail() }}
                            @if (!$loop->last)
                                ,&nbsp;
                            @endif
                        @endforeach
                    </div>
                </div>
            @endif
            @if ($mailMessage->getHeader(HeaderConsts::CC) && $mailMessage->getHeader(HeaderConsts::CC)->getRawValue())
                <div class="row bg-warning ">
                    <div class="form-control-static col-md-1 col-sm-1"><strong>Κοιν:</strong></div>
                    <div class="form-control-static col-md-11 col-sm-11">
                        @foreach ($mailMessage->getHeader(HeaderConsts::CC)->getAddresses() as $getCc)
                            {{ $getCc->getName() ?? null }}{{ $getCc->getName() ? '<' . $getCc->getEmail() . '>' : $getCc->getEmail() }}
                            @if (!$loop->last)
                                ,&nbsp;
                            @endif
                        @endforeach
                    </div>
                </div>
            @endif
            @if ($mailMessage->getHeader(HeaderConsts::REPLY_TO) && $mailMessage->getHeader(HeaderConsts::REPLY_TO)->getRawValue())
                <div class="row bg-warning ">
                    <div class="form-control-static col-md-1 col-sm-1"><strong>Απάντηση:</strong></div>
                    <div class="form-control-static col-md-11 col-sm-11">
                        @foreach ($mailMessage->getHeader(HeaderConsts::REPLY_TO)->getAddresses() as $getReplyTo)
                            {{ $getReplyTo->getName() ?? null }}{{ $getReplyTo->getName() ? '<' . $getReplyTo->getEmail() . '>' : $getReplyTo->getEmail() }}
                            @if (!$loop->last)
                                ,&nbsp;
                            @endif
                        @endforeach
                    </div>
                </div>
            @endif
            <hr>
            @if (strlen($bodyHtml))
                <div class="row">
                    <div class="form-control-static col-md-12 col-sm-12  ">{!! str_replace('iso-8859-7', 'utf-8', $bodyHtml) !!}</div>
                </div>
            @endif
            @if (strlen($bodyHtml) && strlen($bodyText))
                <hr>
            @endif
            @if (strlen($bodyText))
                <div class="row">
                    <div class="form-control-static col-md-12 col-sm-12  small"
                        style="white-space: pre-wrap; overflow: hidden">{{ $bodyText }}</div>
                </div>
            @endif
            <hr>
            @if ($mailMessage->getAttachmentCount())
                <div class="row bg-warning">
                    <div class="form-control-static col-md-2 col-sm-2"><strong>Συνημμένα:</strong></div>
                    <div class="form-control-static col-md-10 col-sm-10 ">
                        @foreach ($mailMessage->getAllAttachmentParts() as $key => $attachment)
                            @php
                                $filename = $attachment->getFilename();
                            @endphp
                            {{ $filename }}
                            @if (!$loop->last)
                                , &nbsp;
                            @endif
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>
</body>

</html>
