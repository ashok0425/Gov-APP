<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="UTF-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <meta http-equiv="X-UA-Compatible" content="ie=edge" />
        <title>Login | {{ cms('meta_title') }}</title>
        <link rel="shortcut icon" href="{{ cms('fevicon') ? getImage(cms('fevicon')) : asset('mobile/img/app-logo.png') }}" />
        {{-- toastr --}}
        <link
            rel="stylesheet"
            href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css"
        />

        <style>
            @import url('https://fonts.googleapis.com/css?family=Poppins:400,500,300,200,700');

            *,
            *::before,
            *::after {
                box-sizing: border-box;
            }

            body {
                margin: 0;
                -webkit-text-size-adjust: 100%;
                background-color: white;
                font-family: Poppins, 'Helvetica Neue', sans-serif;
            }

            .error-message {
                color: #ff2222;
            }

            .bg {
                background-image: linear-gradient(
                    to right bottom,
                    #9a9a9a,
                    #848484,
                    #6f6f6f,
                    #5a5a5a,
                    #464646,
                    #3b3b3b,
                    #303030,
                    #252525,
                    #1f1f1f,
                    #191919,
                    #141414,
                    #0c0c0c
                );
                background-size: 400% 400%;
                animation: gradient 15s ease infinite;
            }

            .columns {
                display: flex;
                align-items: center;
                justify-content: center;
                min-height: 100vh;
                min-height: 100dvh;
                padding: 24px 16px;
                background-image: url('https://res.cloudinary.com/www-santhoshthomas-xyz/image/upload/v1620796347/portfolio/bg8_ub3ck3.png');
                background-size: contain;
                background-repeat: no-repeat;
                animation-name: MOVE-BG;
                animation-duration: 2s;
                animation-timing-function: linear;
                animation-iteration-count: infinite;
                animation-fill-mode: forwards;
                animation-direction: alternate;
            }

            @keyframes fadeIn {
                from {
                    opacity: 0;
                }

                to {
                    opacity: 1;
                }
            }

            @keyframes gradient {
                0% {
                    background-position: 0% 50%;
                }

                50% {
                    background-position: 100% 50%;
                }

                100% {
                    background-position: 0% 50%;
                }
            }

            @keyframes MOVE-BG {
                from {
                    background-size: 80%;
                }

                to {
                    background-size: 84%;
                }
            }

            @keyframes MOVE-BG-MOBILE {
                from {
                    background-size: 90%;
                }

                to {
                    background-size: 110%;
                }
            }

            .login-box {
                animation: fadeIn 1s;
                z-index: 10;
                border-radius: 5px;
                position: relative;
                box-shadow: rgba(0, 0, 0, 0.24) 0px 3px 8px;
                width: 100%;
                max-width: 420px;
                min-height: 200px;
                padding: clamp(2rem, 7vw, 4rem) clamp(1.25rem, 6vw, 3rem);
                background-color: white;
            }

            .login-box a {
                text-decoration: none;
            }

            .login-box .login {
                display: none;
            }

            .login-box .signin {
                animation: fadeIn 0.8s;
            }

            .login-box .signup {
                animation: fadeIn 0.8s;
            }

            .login-box .action p {
                display: inline;
            }

            .login-box .action .signup {
                float: right;
                font-weight: 700;
            }

            .login-box h1 {
                font-size: clamp(1.5rem, 6vw, 2rem);
                margin: 0 0 .5rem;
            }

            .login-box .input-field {
                width: 100%;
                position: relative;
            }

            .login-box .input-field i {
                position: relative;
                position: absolute;
                top: 10px;
                left: 50px;
            }

            .login-box .input-field #password {
                background: url(https://res.cloudinary.com/www-santhoshthomas-xyz/image/upload/v1620796331/portfolio/lock_dnkpk8.png)
                    no-repeat 5%;
                background-size: 20px;
                z-index: 50;
            }

            .login-box .input-field #email {
                background: url(https://res.cloudinary.com/www-santhoshthomas-xyz/image/upload/v1620796341/portfolio/name_1_rgo5hw.png)
                    no-repeat 5%;
                background-size: 20px;
                z-index: 50;
            }

            .login-box .input-field #tel {
                background: url('../../../assets/telephone.png') no-repeat 5%;
                background-size: 20px;
                z-index: 50;
            }

            .login-box .input-field input {
                box-shadow: rgba(0, 0, 0, 0.24) 0px 3px 8px;
                width: 100%;
                display: block;
                padding: 14px 16px 14px 48px;
                margin: 22px 0;
                font-family: inherit;
                font-size: 16px; /* 16px keeps iOS from zooming in on focus */
                border: none;
                border-left: 4px solid #0e1776;
                border-radius: 4px;
            }

            .login-box-button {
                position: relative;
                margin-top: 2rem;
                display: flex;
                justify-content: center;
                align-items: center;
            }

            .login-box-button button {
                padding: 0.85rem 2rem;
                font-family: inherit;
                font-size: 1rem;
                border-radius: 4px;
                cursor: pointer;
                background: #0e1776;
                color: white;
                font-weight: 800;
                border: none;
                transition: all 1s ease-in;
                background-position: 0;
            }

            .login-box-button button:active {
                background-image: linear-gradient(
                    to right top,
                    #0e1776,
                    #091b97,
                    #031db9,
                    #011edc,
                    #081dff
                );
                background-position: 400%;
                transform: scale(1.1);
            }

            .login-box .topline {
                display: inline-block;
                position: relative;
                position: relative;
            }

            .login-box .topline:after {
                content: '';
                position: absolute;
                width: 40%;
                transform: scaleX(1);
                height: 5px;
                top: -5px;
                left: 0;
                background-color: #0e1776;
            }

            @media screen and (max-width: 776px) {
                .columns {
                    background-size: 110%;
                    background-position: center;
                    animation-name: MOVE-BG-MOBILE;
                }

                .login-box .input-field input {
                    margin: 18px 0;
                    background-size: 18px !important;
                }

                .login-box-button {
                    margin-top: 1.5rem;
                }

                .login-box-button button {
                    width: 100%;
                }
            }

            @media screen and (max-width: 360px) {
                .login-box {
                    box-shadow: rgba(0, 0, 0, 0.18) 0px 2px 6px;
                }

                .login-box .input-field input {
                    padding-left: 42px;
                }
            }
        </style>
        @include('partials.clarity')
    </head>
    <body>
        <div class="bg">
            <div class="columns">
                <div class="login-box">
                    <form action="{{ route('login') }}" method="POST">
                        @csrf
                        <div class="signin" [hidden]="login">
                            <h1 class="topline">Admin Login</h1>
                            <br />
                            <div class="input-field">
                                <input
                                    id="email"
                                    type=""
                                    name="email"
                                    formControlName="email"
                                    placeholder="Input your Email"
                                />
                            </div>

                            <div class="input-field">
                                <input
                                    id="password"
                                    type="password"
                                    name="password"
                                    formControlName="password"
                                    placeholder="Password"
                                />
                            </div>

                            <div class="login-box-button">
                                <button type="submit">
                                    <i class="fas fa-sign-in-alt"></i>
                                    LOG IN
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
        {{-- toastr --}}
        <script
            type="text/javascript"
            src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/js/toastr.min.js"
        ></script>
        {{-- toastr --}}
        <script>
            @if(Session::has('message'))//toatser

              var type="{{ Session::get('alert-type','info') }}"
              switch(type){
                  case 'info':
                       toastr.info("{{ Session::get('message') }}");
                       break;
                  case 'success':
                      toastr.success("{{ Session::get('message') }}");
                      break;
                  case 'warning':
                     toastr.warning("{{ Session::get('message') }}");
                      break;
                  case 'error':
                      toastr.error("{{ Session::get('message') }}");
                      break;
              }
            @endif
        </script>
        @include('partials.password-toggle')
        <script src="{{ asset('admin/js/no-autofill.js') }}?v=1"></script>
    </body>
</html>
